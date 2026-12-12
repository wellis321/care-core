<?php
declare(strict_types=1);

/**
 * Bring the API keys already given to the suite's products up to what connect-product.php gives now. Keys made before 12 Dec 2026 allow 120
 * requests a minute, which is too few, and Learning Core's and EngageTrack's could not write a finished course back.
 * Only keys named for a product on a real installation, "Product name (app-....)", are looked at. The key itself does not change.
 *   php scripts/widen-product-keys.php            shows what would change
 *   php scripts/widen-product-keys.php --apply    makes the changes and records them in the audit trail
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Actor;
use App\Core\Audit;
use App\Core\Database as DB;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$apply = in_array('--apply', $argv, true);
$extra = ['Learning Core' => ['compliance.write'], 'EngageTrack' => ['compliance.read', 'compliance.write']];
$n = 0;
foreach (DB::all("SELECT id, organisation_id, name, scopes, rate_limit_per_minute FROM api_keys WHERE revoked_at IS NULL AND name LIKE '% (app-%' ORDER BY organisation_id, name") as $k) {
    $scopes = array_values(array_filter(array_map('trim', explode(',', (string) $k['scopes']))));
    $product = trim((string) strstr((string) $k['name'], ' (', true));
    $add = array_values(array_diff($extra[$product] ?? [], $scopes));
    $limit = max(600, (int) $k['rate_limit_per_minute']);
    if (!$add && $limit === (int) $k['rate_limit_per_minute']) {
        echo "ok      {$k['name']}: {$k['rate_limit_per_minute']} a minute\n";
        continue;
    }
    $what = ($limit !== (int) $k['rate_limit_per_minute'] ? "{$k['rate_limit_per_minute']} to $limit a minute" : '') . ($add ? ' add ' . implode(', ', $add) : '');
    echo ($apply ? 'changed ' : 'would   ') . "{$k['name']}: " . trim($what) . "\n";
    if ($apply) {
        DB::run('UPDATE api_keys SET scopes = ?, rate_limit_per_minute = ? WHERE id = ?', [implode(',', array_merge($scopes, $add)), $limit, $k['id']]);
        Audit::record((int) $k['organisation_id'], Actor::system('server'), 'apikey.widened', 'api_key', null, 'Widened the key "' . $k['name'] . '": ' . trim($what));
    }
    $n++;
}
echo $n . ($apply ? " changed\n" : " would change (run again with --apply)\n");
