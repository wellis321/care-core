<?php
declare(strict_types=1);

namespace App\Modules\Identity;

use App\Core\Config;
use App\Core\Database as DB;
use App\Core\Mailer;

/** The few messages Care Core sends about a login. Each says what happened and what to do, and nothing about anyone else. */
final class AccountMail
{
    private static function org(int $orgId): string
    {
        return (string) (DB::value('SELECT name FROM organisations WHERE id = ?', [$orgId]) ?: 'your organisation');
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** An invitation to choose a password. Returns whether the mail server accepted it. */
    public static function invite(int $orgId, string $email, string $token): bool
    {
        $org = self::org($orgId);
        return Mailer::send($orgId, 'invitation', $email, 'Your Care Core login at ' . $org,
            '<p>Hello,</p><p>' . self::e($org) . ' has given you a login for Care Core, where your staff record and your work are kept.</p>'
            . '<p>Choose a password to start using it.</p>' . Mailer::button(Config::appUrl() . '/invite/' . $token, 'Choose your password')
            . '<p>The link works once and lasts 7 days. If it has run out, ask your manager or administrator for a new one.</p>'
            . '<p>If you were not expecting this, you can ignore it: nothing happens unless the link is used.</p>');
    }

    public static function reset(int $orgId, string $email, string $token): bool
    {
        return Mailer::send($orgId, 'password reset', $email, 'Choose a new Care Core password',
            '<p>Hello,</p><p>Someone asked to choose a new password for your Care Core login at ' . self::e(self::org($orgId)) . '.</p>'
            . Mailer::button(Config::appUrl() . '/reset/' . $token, 'Choose a new password')
            . '<p>The link works once and lasts 1 hour.</p>'
            . '<p>If that was not you, ignore this message. Your password stays as it is and nobody can use the link without your email.</p>');
    }

    /** Sent when a password has been changed, so a change the person did not make does not go unnoticed. */
    public static function passwordChanged(int $orgId, string $email): bool
    {
        return Mailer::send($orgId, 'password changed', $email, 'Your Care Core password was changed',
            '<p>Hello,</p><p>The password for your Care Core login at ' . self::e(self::org($orgId)) . ' has just been changed.</p>'
            . '<p>If you did this, there is nothing more to do.</p>'
            . '<p>If you did not, tell an administrator at your organisation straight away, and choose a new password from the sign-in page (“Forgotten your password?”).</p>');
    }

    public static function test(int $orgId, string $email): bool
    {
        return Mailer::send($orgId, 'test', $email, 'Care Core test message',
            '<p>Hello,</p><p>This is a test message from Care Core at ' . self::e(self::org($orgId)) . '. If you are reading it, email is working.</p>'
            . '<p>If it arrived in junk or spam, mark it as “not junk” and ask whoever looks after your email whether the sending address is set up correctly.</p>');
    }
}
