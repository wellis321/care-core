<?php
declare(strict_types=1);

/**
 * Write the settings file for a new REAL installation (never a demonstration), once. It refuses if .env already exists.
 *   php scripts/init-env.php --url=https://app.example.org --db=NAME --user=USER --pass=PASSWORD [--mail-from=/path/to/another/.env]
 * --mail-from copies the mail server settings (SMTP_*, MAIL_FROM, MAIL_FROM_NAME) from another installation's file, so the
 * mailbox password never has to be typed or shown again. APP_KEY is made here; back it up separately and never change it.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$o = getopt('', ['url:', 'db:', 'user:', 'pass:', 'mail-from::']);
$env = dirname(__DIR__) . '/.env';
if (is_file($env)) {
    fwrite(STDERR, ".env already exists: nothing changed.\n");
    exit(1);
}
foreach (['url', 'db', 'user', 'pass'] as $k) {
    if (empty($o[$k])) {
        fwrite(STDERR, "Usage: php scripts/init-env.php --url=https://app.example.org --db=NAME --user=USER --pass=PASSWORD [--mail-from=/path/.env]\n");
        exit(1);
    }
}
if (!preg_match('~^https://[a-z0-9.-]+$~', (string) $o['url']) || stripos((string) $o['db'], 'demo') !== false) {
    fwrite(STDERR, "The address must be https with no path, and the database must not be a demonstration one.\n");
    exit(1);
}
$quote = static fn(string $v): string => preg_match('/[\s#"\']/', $v) ? '"' . str_replace('"', '', $v) . '"' : $v;
$lines = [
    'APP_ENV=production', 'APP_DEBUG=false', 'APP_URL=' . $o['url'],
    'DB_HOST=127.0.0.1', 'DB_PORT=3306', 'DB_NAME=' . $o['db'], 'DB_USER=' . $o['user'], 'DB_PASS=' . $quote((string) $o['pass']),
    'DEMO_MODE=false', 'APP_KEY=' . base64_encode(random_bytes(32)),
];
$mail = 0;
if (!empty($o['mail-from']) && is_file((string) $o['mail-from'])) {
    foreach (file((string) $o['mail-from'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (preg_match('/^\s*(SMTP_[A-Z]+|MAIL_FROM|MAIL_FROM_NAME)\s*=/', $line)) {
            $lines[] = trim($line);
            $mail++;
        }
    }
}
file_put_contents($env, implode("\n", $lines) . "\n", LOCK_EX);
chmod($env, 0600);
echo "Settings written for {$o['url']} (database {$o['db']}; $mail mail settings copied). Back up APP_KEY separately.\n";
