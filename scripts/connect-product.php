<?php
declare(strict_types=1);

/**
 * Give another product of the suite what it needs to join this Care Core, from the server, without anyone seeing a secret:
 * a read-only API key (people, staff, teams, and who is supported), a webhook to the product so changes reach it at once, and a client for
 * "Sign in with Care Core". Everything is written to a hand-over file (owner-readable only) which the product's own
 * script reads and then deletes.
 *   php scripts/connect-product.php <organisation-slug> "Incident Core" https://incidents.example.org --out=/path/handover.json
 *   php scripts/connect-product.php <organisation-slug> "Policy Core" https://policies.example.org --out=/path/handover.json --scopes=people.read,staff.read,teams.read,webhooks.manage --no-webhook
 *   php scripts/connect-product.php <organisation-slug> "Digital ID" https://id.example.org --out=/path/handover.json --scopes=people.read,staff.read,compliance.read,webhooks.manage --no-webhook --callback=/care-core-login.php
 * --callback is the path Care Core sends a person back to after signing them in, for a product that does not use /login/care-core/callback.
 * It refuses if this organisation already has a key of that name, so it cannot quietly pile up keys: revoke the old one first (Admin > Integrations).
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Api\ApiKeys;
use App\Core\Actor;
use App\Core\Audit;
use App\Core\Config;
use App\Core\Database as DB;
use App\Core\UrlGuard;
use App\Modules\Identity\OidcProvider;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$out = '';
$args = [];
$scopes = ['people.read', 'staff.read', 'teams.read', 'care.read'];
$webhook = true;
$callback = '/login/care-core/callback';
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--out=')) {
        $out = substr($a, 6);
    } elseif (str_starts_with($a, '--scopes=')) {
        $scopes = array_values(array_filter(array_map('trim', explode(',', substr($a, 9)))));   // for a product that needs a different set (Policy Core: no care.read, but webhooks.manage)
    } elseif (str_starts_with($a, '--callback=')) {
        $callback = substr($a, 11);
    } elseif ($a === '--no-webhook') {
        $webhook = false;   // the product asks Care Core for its own webhook once it is connected
    } else {
        $args[] = $a;
    }
}
[$slug, $name, $url] = $args + ['', '', ''];
$url = rtrim((string) $url, '/');
$org = $slug !== '' ? DB::one('SELECT * FROM organisations WHERE slug = ?', [$slug]) : null;
if (!$org || trim((string) $name) === '' || $out === '' || UrlGuard::problem($url) !== null || !preg_match('~^/[A-Za-z0-9_./-]*$~', $callback) || str_contains($callback, '..') || str_starts_with($callback, '//')) {
    fwrite(STDERR, "Usage: php scripts/connect-product.php <organisation-slug> \"Product name\" https://product.example.org --out=/path/handover.json\n" . ($slug !== '' && !$org ? "No organisation has the slug \"$slug\".\n" : ''));
    exit(1);
}
$orgId = (int) $org['id'];
$keyName = $name . ' (' . parse_url($url, PHP_URL_HOST) . ')';
if (DB::value('SELECT 1 FROM api_keys WHERE organisation_id = ? AND name = ? AND revoked_at IS NULL', [$orgId, $keyName])) {
    fwrite(STDERR, "\"{$org['name']}\" already has a key called \"$keyName\". Revoke it first if you mean to connect again.\n");
    exit(1);
}
$actor = Actor::system('server');
try {
    $h = DB::transaction(function () use ($orgId, $keyName, $name, $url, $actor, $scopes, $webhook, $callback) {
        // 600 a minute: a product re-reads the company when something changes, and a busy morning of changes must not leave it refused.
        $key = ApiKeys::create($orgId, $keyName, $scopes, null, null, 600, null, $actor);
        $secret = null;
        if ($webhook) {
            $secret = bin2hex(random_bytes(20));
            $hook = $url . '/integrations/care-core/webhook';
            DB::insert('webhook_endpoints', ['organisation_id' => $orgId, 'url' => $hook, 'secret' => $secret, 'event_types' => '*']);
            Audit::record($orgId, $actor, 'webhook.created', 'webhook', null, 'Added a webhook to ' . $hook);
        }
        $client = OidcProvider::registerClient($orgId, $name, [$url . $callback], $actor);
        return ['care_core_url' => Config::appUrl(), 'api_key' => $key['token'], 'webhook_secret' => $secret, 'client_id' => $client['client_id'], 'client_secret' => $client['secret']];
    });
} catch (Throwable $e) {
    fwrite(STDERR, 'Not done: ' . $e->getMessage() . "\n");
    exit(1);
}
$old = umask(0077);
$ok = file_put_contents($out, json_encode($h, JSON_UNESCAPED_SLASHES)) !== false;
umask($old);
if (!$ok) {
    fwrite(STDERR, "The key, webhook and sign-in client were made but the hand-over file could not be written. Revoke them (Admin > Integrations, Single sign-in) and try again.\n");
    exit(1);
}
@chmod($out, 0600);
echo "\"{$org['name']}\" is ready for $name at $url: a key (" . implode(', ', $scopes) . "), " . ($webhook ? 'a webhook' : 'no webhook (the product asks for its own)') . " and a sign-in client. Hand-over file written (run the product's connect script, which deletes it).\n";
