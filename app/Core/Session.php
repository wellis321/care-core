<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public const IDLE = 7200;        // 2 hours without a request
    public const ABSOLUTE = 43200;   // 12 hours since signing in

    public static function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        // This installation's own folder: sites sharing a server must not be able to read or accept each other's sessions.
        $dir = ROOT_PATH . '/storage/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE);
        session_name('carecore');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        self::expire(time());
    }

    /** End a signed-in session that has been idle too long, or open too long however busy. */
    public static function expire(int $now): void
    {
        if (isset($_SESSION['user_id'])) {
            $since = (int) ($_SESSION['auth_time'] ?? 0);
            if ($now - (int) ($_SESSION['seen'] ?? $since) > self::IDLE || $now - $since > self::ABSOLUTE) {
                $_SESSION = [];
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
            }
        }
        $_SESSION['seen'] = $now;
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = [$type, $message];
    }

    /** @return list<array{0:string,1:string}> */
    public static function takeFlash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }

    /** A secret to show once on the next page (an API key, an invitation link): kept apart from ordinary messages. @param array{title:string,note:string,value:string,label:string} $secret */
    public static function reveal(array $secret): void
    {
        $_SESSION['reveal'] = $secret;
    }

    /** @return array{title:string,note:string,value:string,label:string}|null */
    public static function takeReveal(): ?array
    {
        $r = $_SESSION['reveal'] ?? null;
        unset($_SESSION['reveal']);
        return is_array($r) ? $r : null;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }
}
