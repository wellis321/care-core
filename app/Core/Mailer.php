<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Outgoing email over authenticated SMTP, with no library: a small client over a stream socket.
 *
 *   SMTP_HOST=smtp.example.com   SMTP_PORT=465   SMTP_SECURE=ssl (465) | tls (STARTTLS, usually 587)
 *   SMTP_USER=accounts@example.org   SMTP_PASS=...   MAIL_FROM=accounts@example.org   MAIL_FROM_NAME=Care Core
 *
 * Care Core works without it: when email is not set up, invitation links are shown on screen as before and there is no
 * "forgotten your password" link. The public demonstration never sends (its people are invented).
 * Every attempt is written to email_log: who, the subject, whether the mail server took it. Never the message.
 */
final class Mailer
{
    /** Tests replace the mail server with this: fn(string $to, string $subject, string $html): void, throwing to refuse. */
    public static ?\Closure $transport = null;

    /** @var list<\Closure> work put off until the page has been sent (see later()) */
    private static array $queue = [];

    public static function from(): string
    {
        return strtolower(trim((string) (Config::get('MAIL_FROM') ?: Config::get('SMTP_USER', ''))));
    }

    public static function configured(): bool
    {
        if (self::$transport !== null) {
            return true;
        }
        return !Config::demo() && (string) Config::get('SMTP_HOST', '') !== '' && filter_var(self::from(), FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * An address that can never receive mail: the endings set aside for tests and examples (RFC 2606 and 6761). Sample and
     * demonstration people have them. Trying them only makes bounces, which harm the standing of the mailbox we send from.
     */
    public static function madeUp(string $address): bool
    {
        $domain = strtolower(rtrim(substr((string) strrchr(trim($address), '@'), 1), '.'));
        return preg_match('/(^|\.)(invalid|test|example|localhost)$|(^|\.)example\.(com|net|org)$/', $domain) === 1;
    }

    /** Would this message go to a real mail server although nobody can receive it? A stand-in on this same machine (for testing) is let through. */
    private static function undeliverable(string $to): bool
    {
        return self::$transport === null && self::madeUp($to) && !in_array(strtolower(trim((string) Config::get('SMTP_HOST'))), ['127.0.0.1', 'localhost', '::1'], true);
    }

    /** Send one message. Returns whether the mail server accepted it; never throws. $html is the body inside our plain wrapper. */
    public static function send(?int $orgId, string $kind, string $to, string $subject, string $html, bool $evenInDemo = false): bool
    {
        $to = strtolower(trim($to));
        $error = null;
        try {
            // $evenInDemo is for the server's own test script only: the address is one its operator typed.
            if (!self::configured() && !($evenInDemo && (string) Config::get('SMTP_HOST', '') !== '')) {
                throw new \RuntimeException('Email is not set up.');
            }
            if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
                throw new \RuntimeException('That is not an email address.');
            }
            if (self::undeliverable($to)) {
                throw new \RuntimeException('Not sent: that is a made-up address (an ending kept for tests and examples), so no mail can reach it.');
            }
            $html = self::wrap($html);
            if (self::$transport !== null) {
                (self::$transport)($to, $subject, $html);
            } else {
                self::smtp($to, $subject, $html);
            }
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 300);
        }
        try {
            Database::insert('email_log', ['organisation_id' => $orgId, 'kind' => $kind, 'recipient' => mb_substr($to, 0, 190), 'subject' => mb_substr($subject, 0, 200),
                'ok' => $error === null ? 1 : 0, 'error' => $error, 'sent_at' => gmdate('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            error_log('Care Core: could not write the email log: ' . $e->getMessage());
        }
        return $error === null;
    }

    /**
     * Do something after the page has been sent. Used for "forgotten your password", so the page answers just as fast
     * whether or not the address has a login (otherwise the wait for the mail server would give it away).
     */
    public static function later(\Closure $work): void
    {
        self::$queue[] = $work;
    }

    /** Run what was put off. Called once the response has gone; tests call it themselves. */
    public static function flush(): void
    {
        $queue = self::$queue;
        self::$queue = [];
        foreach ($queue as $work) {
            try {
                $work();
            } catch (\Throwable $e) {
                error_log('Care Core: deferred email failed: ' . $e->getMessage());
            }
        }
    }

    public static function pending(): bool
    {
        return self::$queue !== [];
    }

    /** A link styled as a button, for the body of a message. */
    public static function button(string $url, string $label): string
    {
        $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return '<p style="margin:20px 0"><a href="' . $u . '" style="display:inline-block;background:#0b4f4a;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:6px">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<p style="font-size:13px;color:#4a5a5c">If the button does not work, copy this address into your browser:<br><a href="' . $u . '" style="color:#0b4f4a;word-break:break-all">' . $u . '</a></p>';
    }

    private static function wrap(string $inner): string
    {
        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5;color:#12282a;max-width:34rem">' . $inner
            . '<p style="font-size:13px;color:#4a5a5c;border-top:1px solid #d9dedd;padding-top:12px;margin-top:24px">This message was sent by Care Core because of something done on your account. Nobody reads replies to it.</p></div>';
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace('/[\r\n\x00]+/', ' ', $s));
    }

    private static function encode(string $s): string
    {
        $s = self::clean($s);
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    public static function toText(string $html): string
    {
        $t = (string) preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html);
        $t = (string) preg_replace('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace("/[ \t]+\n|\n{3,}/", "\n\n", $t));
    }

    /** @return array{0:int,1:string} */
    private static function read($fp): array
    {
        $text = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $text .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return [(int) substr($text, 0, 3), trim($text)];
    }

    private static function cmd($fp, string $cmd, array $ok): void
    {
        fwrite($fp, $cmd . "\r\n");
        [$code, $text] = self::read($fp);
        if (!in_array($code, $ok, true)) {
            // Never put the user name or password in an error: only name well-known commands.
            $label = preg_match('/^(EHLO|MAIL FROM|RCPT TO|DATA|STARTTLS|AUTH LOGIN)\b/', $cmd, $m) ? $m[1] : 'signing in to the mail server';
            throw new \RuntimeException("Mail server refused $label: $text");
        }
    }

    private static function smtp(string $to, string $subject, string $html): void
    {
        $host = (string) Config::get('SMTP_HOST');
        $port = (int) Config::get('SMTP_PORT', '465') ?: 465;
        $secure = strtolower((string) Config::get('SMTP_SECURE', '')) ?: ($port === 465 ? 'ssl' : 'tls');
        $from = self::from();
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
        $user = (string) Config::get('SMTP_USER', '');

        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT);
        if (!$fp) {
            throw new \RuntimeException("Could not reach the mail server: $errstr ($errno)");
        }
        stream_set_timeout($fp, 15);
        try {
            [$code, $text] = self::read($fp);
            if ($code !== 220) {
                throw new \RuntimeException("Mail server greeting: $text");
            }
            self::cmd($fp, "EHLO $domain", [250]);
            if ($secure === 'tls') {
                self::cmd($fp, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('The mail server would not start a secure connection.');
                }
                self::cmd($fp, "EHLO $domain", [250]);
            }
            if ($user !== '') {
                self::cmd($fp, 'AUTH LOGIN', [334]);
                self::cmd($fp, base64_encode($user), [334]);
                self::cmd($fp, base64_encode((string) Config::get('SMTP_PASS', '')), [235]);
            }
            self::cmd($fp, 'MAIL FROM:<' . self::clean($from) . '>', [250]);
            self::cmd($fp, 'RCPT TO:<' . self::clean($to) . '>', [250, 251]);
            self::cmd($fp, 'DATA', [354]);

            $boundary = '=_cc_' . bin2hex(random_bytes(12));
            $part = static fn(string $type, string $content): string => "--$boundary\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content), 76, "\r\n");
            $headers = implode("\r\n", [
                'To: ' . self::clean($to),
                'Subject: ' . self::encode($subject),
                'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
                'From: ' . self::encode((string) Config::get('MAIL_FROM_NAME', 'Care Core')) . ' <' . self::clean($from) . '>',
                'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
                'MIME-Version: 1.0',
                'Auto-Submitted: auto-generated',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ]);
            $body = $part('text/plain', self::toText($html)) . $part('text/html', $html) . "--$boundary--\r\n";
            fwrite($fp, preg_replace('/^\./m', '..', $headers . "\r\n\r\n" . $body) . "\r\n.\r\n");   // dot-stuffing
            [$code, $text] = self::read($fp);
            if ($code !== 250) {
                throw new \RuntimeException("Mail server rejected the message: $text");
            }
            @fwrite($fp, "QUIT\r\n");
        } finally {
            @fclose($fp);
        }
    }
}
