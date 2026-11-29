<?php
declare(strict_types=1);

namespace App\Modules\Identity;

use App\Core\Actor;
use App\Core\Audit;
use App\Core\Database as DB;
use App\Core\DomainException;
use App\Core\Mailer;

/**
 * "Forgotten your password": a one-time link by email, good for an hour.
 * Asking never changes anything: the current password keeps working until the link is used, so nobody can lock a
 * colleague out by typing their address. The answer on screen is the same whether or not the address has a login.
 */
final class PasswordReset
{
    public const MINUTES = 60;
    private const PER_EMAIL = 3;    // requests an hour for one address
    private const PER_IP = 10;      // requests an hour from one place

    /** Record a request and, when it is for a login that may use a password, email a link once the page has been sent. */
    public static function request(string $email, string $ip): void
    {
        $email = mb_substr(strtolower(trim($email)), 0, 190);
        $ip = mb_substr($ip, 0, 45);
        if ($email === '') {
            return;
        }
        $since = gmdate('Y-m-d H:i:s', time() - 3600);
        $byEmail = (int) DB::value('SELECT COUNT(*) FROM password_resets WHERE email = ? AND created_at > ?', [$email, $since]);
        $byIp = (int) DB::value('SELECT COUNT(*) FROM password_resets WHERE ip = ? AND created_at > ?', [$ip, $since]);
        $row = ['email' => $email, 'ip' => $ip, 'created_at' => gmdate('Y-m-d H:i:s')];
        $user = DB::one('SELECT * FROM users WHERE email = ?', [$email]);
        $send = $byEmail < self::PER_EMAIL && $byIp < self::PER_IP && Mailer::configured() && $user && self::eligible($user);
        $token = null;
        if ($send) {
            $token = bin2hex(random_bytes(24));
            $row += ['user_id' => (int) $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::MINUTES * 60)];
        }
        DB::insert('password_resets', $row);
        if ($token !== null) {
            $org = (int) $user['organisation_id'];
            Mailer::later(static fn() => AccountMail::reset($org, $email, $token));
        }
    }

    /** A login that is in use and may sign in with a password. Invited logins have no password yet: they need their invitation. */
    private static function eligible(array $user): bool
    {
        return UserRepo::canSignIn($user) && !empty($user['password_hash']) && Oidc::passwordAllowed((string) $user['role']) && !UserRepo::isDemoAccount((string) $user['email']);
    }

    /** The login a link is for, or null when the link is wrong, used, out of date, or the login can no longer sign in. @return array<string,mixed>|null */
    public static function find(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }
        $user = DB::one('SELECT u.*, r.id AS reset_id FROM password_resets r JOIN users u ON u.id = r.user_id
                         WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > UTC_TIMESTAMP()', [hash('sha256', $token)]);
        return $user && self::eligible($user) ? $user : null;
    }

    /** Set the new password. Every other link for this login stops working, and so does any session opened with the old password. */
    public static function complete(string $token, string $password, string $ip): void
    {
        $user = self::find($token) ?? throw new DomainException('This link has expired or has already been used. Ask for a new one.');
        if ($m = UserRepo::passwordProblem($password)) {
            throw new DomainException($m);
        }
        DB::transaction(function () use ($user, $password, $ip) {
            $now = gmdate('Y-m-d H:i:s');
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'password_changed_at' => UserRepo::passwordStamp($user['password_changed_at'] ?? null)], ['id' => $user['id']]);
            DB::run('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL AND token_hash IS NOT NULL', [$now, $user['id']]);
            DB::run('DELETE FROM login_attempts WHERE email = ?', [strtolower((string) $user['email'])]);
            Audit::record((int) $user['organisation_id'], Actor::system('password reset'), 'user.password_reset', 'user', $user['uuid'], $user['email'] . ' chose a new password from an emailed link', ['ip' => $ip]);
        });
        AccountMail::passwordChanged((int) $user['organisation_id'], (string) $user['email']);
    }

    /** Housekeeping: forget requests older than 30 days. */
    public static function prune(): int
    {
        return DB::run('DELETE FROM password_resets WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount();
    }
}
