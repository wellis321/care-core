<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Database as DB;
use App\Core\Mailer;
use App\Modules\Identity\AccountMail;
use App\Modules\Identity\PasswordReset;
use App\Modules\Identity\UserRepo;

/** Stand in for the mail server: every message lands in the returned list. @return ArrayObject<int,array{to:string,subject:string,html:string}> */
function mail_catch(?string $refuse = null): ArrayObject
{
    $box = new ArrayObject();
    Mailer::$transport = function (string $to, string $subject, string $html) use ($box, $refuse) {
        if ($refuse !== null) {
            throw new RuntimeException($refuse);
        }
        $box[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
    };
    DB::run('DELETE FROM password_resets');
    return $box;
}

function mail_user(int $org, string $password = 'a long enough password'): array
{
    $email = 'em' . bin2hex(random_bytes(4)) . '@example.test';
    $u = UserRepo::create($org, null, $email, 'staff', Fx::actor(), false, $password);
    return DB::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
}

function mail_link(ArrayObject $box, string $kind): string
{
    $last = $box[count($box) - 1]['html'] ?? '';
    return preg_match('~/' . $kind . '/([0-9a-f]{48})~', $last, $m) ? $m[1] : '';
}

test('email: off unless a mail server is set up, and always off in the demonstration', function () {
    Mailer::$transport = null;
    ok(!Mailer::configured(), 'the tests run as a demonstration, which never sends');
    ok(!Mailer::send(Fx::org(), 'test', 'someone@example.test', 'Hello', '<p>Hi</p>'), 'nothing is sent');
    eq(DB::value("SELECT error FROM email_log ORDER BY id DESC LIMIT 1"), 'Email is not set up.');
});

test('email: an invitation carries the one-time link, and the log keeps who and what but never the message', function () {
    $box = mail_catch();
    $org = Fx::org();
    $res = UserRepo::create($org, null, 'Mail.Invitee@Example.test', 'staff', Fx::actor());
    ok(AccountMail::invite($org, 'Mail.Invitee@Example.test', $res['invite_token']));
    eq($box[0]['to'], 'mail.invitee@example.test');
    ok(str_contains($box[0]['html'], '/invite/' . $res['invite_token']) && str_contains($box[0]['html'], '7 days'));
    $log = DB::one('SELECT * FROM email_log ORDER BY id DESC LIMIT 1');
    ok((int) $log['ok'] === 1 && $log['kind'] === 'invitation' && (int) $log['organisation_id'] === $org);
    ok(!str_contains(json_encode($log), $res['invite_token']), 'the link is not in the log');
    UserRepo::acceptInvite($res['invite_token'], 'a brand new password');
    ok(DB::value('SELECT password_changed_at FROM users WHERE id = ?', [$res['id']]) !== null);
    Mailer::$transport = null;
});

test('email: a refused message is recorded with the reason and never throws; the organisation name is safe in the message', function () {
    mail_catch('550 mailbox unavailable');
    $org = Fx::org();
    ok(!AccountMail::test($org, 'x@example.test'));
    $log = DB::one('SELECT * FROM email_log ORDER BY id DESC LIMIT 1');
    ok((int) $log['ok'] === 0 && str_contains((string) $log['error'], '550'));
    ok(!Mailer::send($org, 'test', 'not an address', 'Hi', '<p>Hi</p>'), 'a bad address is refused before the mail server');
    $box = mail_catch();
    DB::update('organisations', ['name' => 'Smith & <b>Sons</b>'], ['id' => $org]);
    AccountMail::test($org, 'x@example.test');
    ok(str_contains($box[0]['html'], 'Smith &amp; &lt;b&gt;Sons&lt;/b&gt;'));
    $text = Mailer::toText($box[0]['html']);
    ok(str_contains($text, 'Smith & <b>Sons</b>') && !str_contains($text, '<p') && !str_contains($text, '<div'), 'the plain-text copy says the same without markup');
    Mailer::$transport = null;
});

test('email: a forgotten password is a one-time link; asking changes nothing; using it replaces the password and tells the owner', function () {
    $box = mail_catch();
    $org = Fx::org();
    $u = mail_user($org);
    PasswordReset::request(strtoupper($u['email']), '10.0.0.1');
    eq(count($box), 0, 'nothing is sent until the page has gone');
    ok(Mailer::pending());
    Mailer::flush();
    eq(count($box), 1);
    $token = mail_link($box, 'reset');
    ok($token !== '' && str_contains($box[0]['html'], '1 hour'));
    ok(!str_contains(json_encode(DB::all('SELECT * FROM password_resets')), $token), 'only a hash of the link is stored');
    Auth::verifyPassword($u['email'], 'a long enough password', '10.0.0.2');   // still works: asking locked nobody out
    eq(PasswordReset::find($token)['email'] ?? null, $u['email']);
    ok(PasswordReset::find('nope') === null && PasswordReset::find(str_repeat('0', 48)) === null);

    throws(fn() => PasswordReset::complete($token, 'short', '10.0.0.1'), 'at least 10');
    PasswordReset::complete($token, 'my new long password', '10.0.0.1');
    throws(fn() => Auth::verifyPassword($u['email'], 'a long enough password', '10.0.0.3'), 'not right');
    Auth::verifyPassword($u['email'], 'my new long password', '10.0.0.4');
    ok(PasswordReset::find($token) === null, 'the link works once');
    throws(fn() => PasswordReset::complete($token, 'another long password', '10.0.0.1'), 'expired or has already been used');
    eq($box[count($box) - 1]['subject'], 'Your Care Core password was changed');
    eq(Fx::count('audit_log', "organisation_id = ? AND action = 'user.password_reset'", [$org]), 1);
    Mailer::$transport = null;
});

test('email: every earlier link dies when one is used, and a link is no good after an hour', function () {
    $box = mail_catch();
    $u = mail_user(Fx::org());
    PasswordReset::request($u['email'], '10.0.1.1'); Mailer::flush(); $first = mail_link($box, 'reset');
    PasswordReset::request($u['email'], '10.0.1.1'); Mailer::flush(); $second = mail_link($box, 'reset');
    ok($first !== $second);
    PasswordReset::complete($second, 'my new long password', '10.0.1.1');
    ok(PasswordReset::find($first) === null, 'the older link stopped too');

    PasswordReset::request($u['email'], '10.0.1.1'); Mailer::flush(); $third = mail_link($box, 'reset');
    DB::run('UPDATE password_resets SET expires_at = ? WHERE token_hash = ?', [gmdate('Y-m-d H:i:s', time() - 5), hash('sha256', $third)]);
    ok(PasswordReset::find($third) === null);
    Mailer::$transport = null;
});

test('email: no password link for an unknown address, an invited, disabled or ended login, or one with no password', function () {
    $box = mail_catch();
    $org = Fx::org();
    PasswordReset::request('nobody@example.test', '10.0.2.1');
    $invited = UserRepo::create($org, null, 'inv' . bin2hex(random_bytes(3)) . '@example.test', 'staff', Fx::actor());
    PasswordReset::request((string) DB::value('SELECT email FROM users WHERE id = ?', [$invited['id']]), '10.0.2.2');
    $off = mail_user($org); UserRepo::disable($org, (int) $off['id'], Fx::actor());
    PasswordReset::request($off['email'], '10.0.2.3');
    $gone = mail_user($org); DB::update('users', ['access_ends_on' => '2020-01-01'], ['id' => $gone['id']]);
    PasswordReset::request($gone['email'], '10.0.2.4');
    $sso = mail_user($org); DB::update('users', ['password_hash' => null], ['id' => $sso['id']]);
    PasswordReset::request($sso['email'], '10.0.2.5');
    PasswordReset::request('', '10.0.2.6');
    ok(!Mailer::pending(), 'nothing was queued');
    eq(count($box), 0);
    eq(Fx::count('password_resets'), 5, 'each real request is still counted');

    // A link already sent stops working if the login is disabled before it is used.
    $u = mail_user($org);
    PasswordReset::request($u['email'], '10.0.2.7'); Mailer::flush();
    $token = mail_link($box, 'reset');
    UserRepo::disable($org, (int) $u['id'], Fx::actor());
    ok(PasswordReset::find($token) === null);
    Mailer::$transport = null;
});

test('email: asking is limited to 3 an hour for an address and 10 an hour from one place', function () {
    $box = mail_catch();
    $org = Fx::org();
    $u = mail_user($org);
    for ($i = 0; $i < 5; $i++) {
        PasswordReset::request($u['email'], '10.0.3.' . $i);
    }
    Mailer::flush();
    eq(count($box), 3, 'the fourth and fifth were not sent');

    $box = mail_catch();
    $many = [];
    for ($i = 0; $i < 12; $i++) {
        $many[] = mail_user($org);
    }
    foreach ($many as $m) {
        PasswordReset::request($m['email'], '10.0.9.9');
    }
    Mailer::flush();
    eq(count($box), 10);
    DB::run('UPDATE password_resets SET created_at = ? WHERE ip = ?', [gmdate('Y-m-d H:i:s', time() - 3700), '10.0.9.9']);
    PasswordReset::request($many[11]['email'], '10.0.9.9');
    Mailer::flush();
    eq(count($box), 11, 'an hour later it works again');
    DB::run('UPDATE password_resets SET created_at = ?', [gmdate('Y-m-d H:i:s', time() - 40 * 86400)]);
    ok(PasswordReset::prune() > 0 && Fx::count('password_resets') === 0);
    Mailer::$transport = null;
});

test('email: a session opened with the old password stops when the password changes; the one that changed it carries on', function () {
    $box = mail_catch();
    $u = mail_user(Fx::org());
    $_SESSION = [];
    Auth::complete($u);
    ok(Auth::user() !== null);
    $elsewhere = $_SESSION;

    $at = UserRepo::changePassword((int) $u['id'], 'a long enough password', 'second long password', Fx::actor());
    eq($box[count($box) - 1]['subject'], 'Your Care Core password was changed');
    $_SESSION['pw_at'] = $at;
    Auth::logout(); $_SESSION = ['user_id' => (int) $u['id'], 'pw_at' => $at];
    ok(Auth::user() !== null, 'the session that made the change stays signed in');

    Auth::logout(); $_SESSION = $elsewhere;
    ok(Auth::user() === null, 'the other session is signed out');

    // And after a reset by email.
    $u = DB::one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    $_SESSION = [];
    Auth::complete($u);
    $open = $_SESSION;
    PasswordReset::request($u['email'], '10.0.4.1'); Mailer::flush();
    PasswordReset::complete(mail_link(new ArrayObject(array_values(array_filter($box->getArrayCopy(), fn($m) => str_contains($m['html'], '/reset/')))), 'reset'), 'third long password', '10.0.4.1');
    Auth::logout(); $_SESSION = $open;
    ok(Auth::user() === null);
    $_SESSION = [];
    Mailer::$transport = null;
});

test('email: upgrading an existing database gives the same tables as a new one', function () {
    $cols = fn(string $t) => array_column(DB::all('SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position', [$t]), 'c');
    $fresh = ['email_log' => $cols('email_log'), 'password_resets' => $cols('password_resets'), 'users' => $cols('users')];
    DB::pdo()->exec('SET FOREIGN_KEY_CHECKS = 0; DROP TABLE email_log, password_resets; ALTER TABLE users DROP COLUMN password_changed_at; SET FOREIGN_KEY_CHECKS = 1;');
    DB::pdo()->exec((string) file_get_contents(ROOT_PATH . '/database/migrations/0017_email.sql'));
    eq(['email_log' => $cols('email_log'), 'password_resets' => $cols('password_resets'), 'users' => $cols('users')], $fresh);
});

test('email: a made-up address is never put to a real mail server', function () {
    foreach (['a@sample.invalid', 'a@demo.lochview.test', 'A@HOUSE.TEST', 'a@x.localhost', 'a@example.com', 'a@mail.example.org', 'a@example.net.'] as $m) {
        ok(Mailer::madeUp($m), "$m is recognised as made up");
    }
    foreach (['a@findcarescotland.com', 'a@gmail.com', 'a@example.co.uk', 'a@myexample.com', 'a@test.nhs.scot', 'a@invalid-homes.org', 'a@contest.org', 'no-at-sign'] as $m) {
        ok(!Mailer::madeUp($m), "$m is treated as real");
    }
    $org = Fx::org();
    Mailer::$transport = null;
    putenv('DEMO_MODE=false');
    putenv('SMTP_HOST=smtp.nowhere.invalid');
    putenv('SMTP_PORT=1');
    putenv('MAIL_FROM=accounts@realdomain.org');
    $why = static fn(): string => (string) DB::value('SELECT error FROM email_log ORDER BY id DESC LIMIT 1');
    try {
        ok(!Mailer::send($org, 'test', 'nobody@sample.invalid', 'Made up', '<p>x</p>'));
        ok(str_contains($why(), 'made-up address'), 'refused before the mail server is contacted, and the log says why: ' . $why());
        ok(!Mailer::send($org, 'test', 'someone@realdomain.org', 'Real', '<p>x</p>'));
        ok($why() !== '' && !str_contains($why(), 'made-up'), 'an ordinary address does go on to the mail server (which here does not exist)');
        putenv('SMTP_HOST=127.0.0.1');
        ok(!Mailer::send($org, 'test', 'nobody@sample.invalid', 'Local stand-in', '<p>x</p>'));
        ok(!str_contains($why(), 'made-up'), 'a stand-in mail server on this machine may still be given test addresses');
    } finally {
        putenv('DEMO_MODE=true');
        putenv('SMTP_HOST');
        putenv('SMTP_PORT');
        putenv('MAIL_FROM');
    }
});

test('privacy: a wrong password is not remembered for more than a day', function () {
    DB::insert('login_attempts', ['email' => 'old.attempt@example.test', 'ip' => '203.0.113.9', 'attempted_at' => gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
    try {
        Auth::verifyPassword('nobody.at.all@example.test', 'wrong', '203.0.113.10');
    } catch (App\Core\DomainException) {
    }
    eq(Fx::count('login_attempts', 'email = ?', ['old.attempt@example.test']), 0, 'older than a day is cleared');
    eq(Fx::count('login_attempts', 'email = ?', ['nobody.at.all@example.test']), 1, 'today\'s still counts towards the limit');
});
