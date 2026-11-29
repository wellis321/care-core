<?php
declare(strict_types=1);

/**
 * Everything Care Core holds for one organisation, in one zip it can open: a spreadsheet and an exact file for every kind of record, and its uploaded files.
 *   php scripts/export-organisation.php <organisation-slug> [--to=DIR] [--password-stdin]
 *   php scripts/export-organisation.php --check     writes nothing: confirms every table and column is accounted for, for every organisation, and that this server can lock a zip
 * With --password-stdin the zip is locked (AES-256) with the password read from standard input, so it is never on the command line:
 *   echo 'the password' | php scripts/export-organisation.php my-org --password-stdin
 * The file is written to storage/exports/ (blocked from the web, readable only by the service) unless --to says otherwise.
 * IT HOLDS PERSONAL INFORMATION, with National Insurance numbers and bank details readable. Hand it over safely, tell the provider the password another way, then delete it here.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database as DB;
use App\Core\ExportMap;

if (in_array('--check', $argv, true)) {
    try {
        $orgs = DB::all('SELECT id FROM organisations ORDER BY id');
        foreach ($orgs as $o) { $plan = App\Core\OrgExport::plan(DB::pdo(), (int) $o['id'], ExportMap::config((int) $o['id'])); }
        if (!$orgs) { $plan = App\Core\OrgExport::plan(DB::pdo(), 0, ExportMap::config(0)); }
    } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    $lock = class_exists('ZipArchive') && defined('ZipArchive::EM_AES_256');
    echo 'Export check: ' . count($plan) . ' kinds of record accounted for, for ' . count($orgs) . ' organisation(s). ' . ($lock ? 'This server can lock a zip with a password.' : 'THIS SERVER CANNOT LOCK A ZIP WITH A PASSWORD.') . "\n";
    exit($lock ? 0 : 1);
}
$slug = '';
$dir = ROOT_PATH . '/storage/exports';
$password = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--to=')) {
        $dir = rtrim(substr($a, 5), '/');
    } elseif ($a === '--password-stdin') {
        $password = rtrim((string) fgets(STDIN), "\r\n");
    } elseif (!str_starts_with($a, '--')) {
        $slug = $a;
    }
}
$org = $slug !== '' ? (int) DB::value('SELECT id FROM organisations WHERE slug = ?', [$slug]) : 0;
if ($org === 0) {
    fwrite(STDERR, "Usage: php scripts/export-organisation.php <organisation-slug> [--to=DIR] [--password-stdin]\nOrganisations here: " . implode(', ', array_column(DB::all('SELECT slug FROM organisations ORDER BY slug'), 'slug')) . "\n");
    exit(1);
}
try {
    $man = ExportMap::run($org, $dir, $password);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Export written: {$man['file']}\n";
echo '  ' . count($man['tables']) . ' kinds of record, ' . number_format(array_sum(array_column($man['tables'], 'rows'))) . ' rows, ' . number_format($man['uploaded_files']['count']) . ' uploaded files, ' . number_format($man['bytes']) . " bytes\n";
echo $man['password_protected'] ? "  Locked with the password you gave.\n" : "  NOT password-protected. Use --password-stdin before sending it anywhere.\n";
echo "  It holds personal information: hand it over safely, then delete it from here.\n";
