<?php
declare(strict_types=1);

/**
 * Send one test message and print what the mail server said.   php scripts/test-email.php you@example.org
 * Works in a demonstration installation too (the address is one you typed), which is how the settings are checked there.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database as DB;
use App\Core\Mailer;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$to = strtolower(trim((string) ($argv[1] ?? '')));
if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Usage: php scripts/test-email.php you@example.org\n");
    exit(1);
}
if ((string) Config::get('SMTP_HOST', '') === '' || filter_var(Mailer::from(), FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Email is not set up: add SMTP_HOST, SMTP_USER and SMTP_PASS (and MAIL_FROM if it differs) to .env.\n");
    exit(1);
}
echo 'Sending from ' . Mailer::from() . ' through ' . Config::get('SMTP_HOST') . ' to ' . $to . " ...\n";
$ok = Mailer::send(null, 'test', $to, 'Care Core test message', '<p>Hello,</p><p>This is a test message from Care Core. If you are reading it, email is working.</p>', true);
if ($ok) {
    echo "The mail server accepted it. Check that it arrives, and whether it lands in the inbox or in junk.\n";
    exit(0);
}
fwrite(STDERR, 'Not sent: ' . (string) DB::value("SELECT error FROM email_log WHERE recipient = ? ORDER BY id DESC LIMIT 1", [$to]) . "\n");
exit(1);
