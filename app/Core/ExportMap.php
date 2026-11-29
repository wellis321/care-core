<?php
declare(strict_types=1);

namespace App\Core;

use App\Modules\Staff\FileStore;
use App\Modules\Staff\StaffRecord;

/**
 * Care Core's map for OrgExport: what is left out of an organisation's export and why, and what must be unsealed on the way out.
 * OrgExport refuses to run if a new table or secret-looking column is not accounted for here, and tests/cases/export.php checks it on every run.
 * The reasons are printed in the export's README for the provider to read: keep them plain.
 */
final class ExportMap
{
    /** @return array<string,mixed> */
    public static function config(int $org): array
    {
        $open = static function (?string $v, string $what): ?string {
            $plain = Crypto::decrypt($v);
            if ($plain === null && Crypto::isEncrypted($v)) {
                throw new \RuntimeException("A sealed $what could not be opened (is APP_KEY the one it was sealed with?). Nothing was exported.");
            }
            return $plain;
        };
        $secret = array_keys(array_filter(StaffRecord::FIELDS, static fn(array $m): bool => !empty($m['secret'])));
        return [
            'product' => 'Care Core',
            'files_dir' => FileStore::root() . '/' . $org,
            'leave_out_tables' => [
                'login_attempts' => 'a short-lived count of wrong sign-in attempts, not tied to any organisation',
                'password_resets' => 'one-hour password reset requests; only a fingerprint of each link is ever kept',
                'recovery_codes' => 'fingerprints of two-step recovery codes, which are sign-in secrets',
                'sso_codes' => 'sign-in codes that last sixty seconds',
                'sso_keys' => 'the signing keys of this installation, shared by every organisation on it',
                'api_rate' => 'a running count of requests, used only to slow down a flood',
                'api_idempotency' => 'short-lived copies of answers already given to another system, kept so a repeat is not done twice',
                'schema_migrations' => 'which database changes this installation has had',
            ],
            'leave_out_columns' => [
                'users.password_hash' => 'a password fingerprint',
                'users.invite_token_hash' => 'the fingerprint of an invitation link',
                'user_security.totp_secret_sealed' => 'the secret behind a two-step sign-in app',
                'api_keys.key_hash' => 'the fingerprint of a key another system signs in with',
                'scim_tokens.token_hash' => 'the fingerprint of a key another system signs in with',
                'sso_clients.secret_hash' => 'the fingerprint of a secret another system signs in with',
                'webhook_endpoints.secret' => 'the secret that signs messages to another system',
                'work_sources.key_sealed' => 'a key for reading another system',
                'interviews.public_token' => 'a private link sent to a candidate',
            ],
            'keep_columns' => ['users.password_changed_at'],
            'readme_warnings' => ['It includes National Insurance numbers and bank details in readable form, where you hold them.'],
            'rows' => [
                'person_profiles' => static function (array $r) use ($open, $secret): array {
                    foreach ($secret as $f) {
                        if (array_key_exists($f, $r)) {
                            $r[$f] = $open($r[$f], 'staff detail');
                        }
                    }
                    return $r;
                },
                'profile_changes' => static function (array $r) use ($open, $secret): array {
                    if (in_array($r['field'] ?? '', $secret, true)) {
                        $r['current_value'] = $open($r['current_value'], 'staff detail');
                        $r['proposed_value'] = $open($r['proposed_value'], 'staff detail');
                    }
                    return $r;
                },
            ],
        ];
    }

    /** Write the export for one organisation into $dir and record that it was done. @return array<string,mixed> the manifest */
    public static function run(int $org, string $dir, ?string $password = null, string $by = 'export script'): array
    {
        $slug = (string) Database::value('SELECT slug FROM organisations WHERE id = ?', [$org]);
        if ($slug === '') {
            throw new \RuntimeException('No such organisation.');
        }
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new \RuntimeException("Cannot create $dir");
        }
        @chmod($dir, 0700);
        $path = rtrim($dir, '/') . '/care-core-export-' . $slug . '-' . gmdate('Ymd-His') . '.zip';
        $man = OrgExport::write(Database::pdo(), $org, $path, self::config($org), $password);
        Audit::record($org, Actor::system($by), 'organisation.exported', 'organisation', null, 'Everything held for the organisation was exported to a file', [
            'rows' => array_sum(array_column($man['tables'], 'rows')), 'files' => $man['uploaded_files']['count'], 'password_protected' => $man['password_protected'],
        ]);
        return $man;
    }
}
