<?php
declare(strict_types=1);

use App\Core\Database as DB;
use App\Core\ExportMap;
use App\Core\OrgExport;
use App\Modules\Documents\DocumentRepo;
use App\Modules\Identity\UserRepo;
use App\Modules\Staff\StaffRecord;

/** Everything inside an export, as one string per entry. @return array<string,string> */
function export_entries(string $zipPath, ?string $password = null): array
{
    $zip = new ZipArchive();
    ok($zip->open($zipPath) === true, 'the export opens');
    if ($password !== null) {
        $zip->setPassword($password);
    }
    $out = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $out[$zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }
    $zip->close();
    return $out;
}

function export_doc(): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'doc');
    $bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    file_put_contents($tmp, $bytes);
    return ['name' => 'contract.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bytes), '_test' => true];
}

/** Two organisations with the same kinds of record. @return array{0:int,1:int,2:array<string,mixed>} */
function export_pair(): array
{
    $a = Fx::org();
    $b = Fx::org();
    $sa = Fx::staff($a, 'Morag', 'Exportable');
    $sb = Fx::staff($b, 'Zebedee', 'Otherorg');
    Fx::supported($a, 'Agnes', 'Keepme');
    Fx::supported($b, 'Quentin', 'Notmine');
    Fx::team($a, 'Rowan export team');
    Fx::team($b, 'Zzz other team');
    foreach ([[$a, $sa, 'JA123456A', '111111'], [$b, $sb, 'AB654321C', '999999']] as [$org, $s, $ni, $sort]) {
        [$clean] = StaffRecord::cleanProfile(['address_line1' => '1 Test Street', 'ni_number' => $ni, 'bank_sort_code' => $sort]);
        StaffRecord::applyProfile($org, $s['person_id'], $clean, Fx::actor());
        DocumentRepo::add($org, $s['person_id'], export_doc(), ['title' => 'Contract ' . $ni, 'category' => 'contract'], Fx::actor());
    }
    UserRepo::create($a, null, 'export.admin' . $a . '@example.test', 'admin', Fx::actor(), false, 'A-long-password-for-export-1');
    return [$a, $b, $sa];
}

test('export: one organisation gets everything of its own and nothing of anyone else\'s', function () {
    [$a, $b] = export_pair();
    $dir = sys_get_temp_dir() . '/cc-export-' . bin2hex(random_bytes(4));
    $man = ExportMap::run($a, $dir);
    $e = export_entries($man['file']);
    $all = implode("\n", $e);

    ok(str_contains($e['spreadsheets/persons.csv'], 'Exportable') && str_contains($e['spreadsheets/persons.csv'], 'Keepme'), 'its own people are there');
    ok(str_contains($e['spreadsheets/teams.csv'], 'Rowan export team'));
    foreach (['Otherorg', 'Zebedee', 'Notmine', 'Zzz other team', 'AB654321C', '99-99-99', 'Contract AB'] as $theirs) {
        ok(!str_contains($all, $theirs), "nothing of the other organisation: $theirs");
    }
    eq($man['tables']['persons']['rows'], Fx::count('persons', 'organisation_id = ?', [$a]));
    eq($man['tables']['organisations']['rows'], 1);
    $items = (int) DB::value('SELECT COUNT(*) FROM checklist_template_items i JOIN checklist_templates t ON t.id = i.template_id WHERE t.organisation_id = ?', [$a]);
    ok($items > 0 && $items < Fx::count('checklist_template_items'), 'there are checklist items for both organisations');
    eq($man['tables']['checklist_template_items']['rows'], $items, 'a table with no organisation column is found through its parent, and only this organisation\'s rows');
    eq($man['tables']['checklist_template_items']['found_by'], 'through checklist_templates');

    // every table in the database is either in the export or named as left out
    $tables = array_column(DB::all("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"), null);
    $names = array_map(static fn(array $r): string => (string) array_values($r)[0], $tables);
    $left = array_keys((array) $man['tables_left_out']);
    foreach ($names as $t) {
        ok(isset($man['tables'][$t]) xor in_array($t, $left, true), "table $t is accounted for exactly once");
        if (isset($man['tables'][$t])) {
            ok(isset($e["spreadsheets/$t.csv"], $e["exact/$t.json"]), "$t has a spreadsheet and an exact file");
            eq(count(json_decode($e["exact/$t.json"], true)), $man['tables'][$t]['rows'], "$t exact rows");
        }
    }
    foreach ($man['checksums_sha256'] as $name => $sum) {
        eq(hash('sha256', $e[$name]), $sum, "checksum of $name");
    }
    ok(str_contains($e['README.txt'], 'WHAT IS LEFT OUT') && str_contains($e['README.txt'], 'users.password_hash'), 'the README says what is left out');
    eq(substr(sprintf('%o', fileperms($man['file'])), -3), '600', 'only the service can read the file');
    eq(Fx::count('audit_log', "organisation_id = ? AND action = 'organisation.exported'", [$a]), 1, 'the export is in the audit trail');
    eq(Fx::count('audit_log', "organisation_id = ? AND action = 'organisation.exported'", [$b]), 0);
    unlink($man['file']);
    rmdir($dir);
});

test('export: sealed staff details come out readable, sign-in secrets do not come out at all', function () {
    [$a] = export_pair();
    $dir = sys_get_temp_dir() . '/cc-export-' . bin2hex(random_bytes(4));
    $man = ExportMap::run($a, $dir);
    $e = export_entries($man['file']);
    $all = implode("\n", $e);

    ok(str_starts_with((string) DB::value('SELECT ni_number FROM person_profiles WHERE organisation_id = ?', [$a]), 'enc2:'), 'sealed in the database');
    ok(str_contains($e['spreadsheets/person_profiles.csv'], 'JA123456A') && preg_match('/11-?11-?11/', $e['exact/person_profiles.json']) === 1, 'readable in the export');
    ok(!str_contains($e['spreadsheets/person_profiles.csv'], 'enc2:') && !str_contains($e['exact/profile_changes.json'], 'enc2:'), 'nothing sealed is handed over as gibberish');
    ok(str_contains($e['README.txt'], 'National Insurance'), 'and the README warns that it is');

    $hash = (string) DB::value('SELECT password_hash FROM users WHERE organisation_id = ? AND password_hash IS NOT NULL LIMIT 1', [$a]);
    ok($hash !== '' && !str_contains($all, $hash), 'no password fingerprint');
    $head = strtok($e['spreadsheets/users.csv'], "\n");
    ok(!str_contains($head, 'password_hash') && !str_contains($head, 'invite_token_hash') && str_contains($head, 'email'), 'the users file has no secret columns');
    foreach (['recovery_codes', 'password_resets', 'sso_keys', 'login_attempts'] as $t) {
        ok(!isset($e["spreadsheets/$t.csv"]) && isset(((array) $man['tables_left_out'])[$t]), "$t is left out and said to be");
    }
    unlink($man['file']);
    rmdir($dir);
});

test('export: uploaded files are in it, intact, and only this organisation\'s', function () {
    [$a, $b] = export_pair();
    $dir = sys_get_temp_dir() . '/cc-export-' . bin2hex(random_bytes(4));
    $man = ExportMap::run($a, $dir);
    $e = export_entries($man['file']);
    $rel = (string) DB::value('SELECT file_path FROM staff_documents WHERE organisation_id = ?', [$a]);
    $other = (string) DB::value('SELECT file_path FROM staff_documents WHERE organisation_id = ?', [$b]);
    ok(isset($e['files/' . substr($rel, strlen($a . '/'))]), 'the document is there under the name the record gives');
    eq(hash('sha256', $e['files/' . substr($rel, strlen($a . '/'))]), hash_file('sha256', DocumentRepo::root() . '/' . $rel), 'byte for byte');
    ok(!array_filter(array_keys($e), static fn(string $n): bool => str_contains($n, basename($other))), 'not the other organisation\'s file');
    eq($man['uploaded_files']['count'], count(array_filter(array_keys($e), static fn(string $n): bool => str_starts_with($n, 'files/'))), 'the manifest counts the files that are there');
    unlink($man['file']);
    rmdir($dir);
});

test('export: with a password every entry is locked', function () {
    [$a] = export_pair();
    $dir = sys_get_temp_dir() . '/cc-export-' . bin2hex(random_bytes(4));
    $man = ExportMap::run($a, $dir, 'correct horse battery staple');
    ok($man['password_protected']);
    $locked = export_entries($man['file']);
    eq($locked['spreadsheets/persons.csv'], '', 'unreadable without the password');
    eq($locked['README.txt'], '', 'the README too');
    $open = export_entries($man['file'], 'correct horse battery staple');
    ok(str_contains($open['spreadsheets/persons.csv'], 'Exportable'), 'readable with it');
    ok(!str_contains((string) file_get_contents($man['file']), 'Exportable'), 'the name is nowhere in the raw file');
    unlink($man['file']);
    rmdir($dir);
});

test('export: it refuses to run when a new table or a secret-looking column is not accounted for', function () {
    [$a] = export_pair();
    $pdo = DB::pdo();
    $says = static function () use ($pdo, $a): string {
        try {
            OrgExport::plan($pdo, $a, ExportMap::config($a));
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        return '';
    };
    eq($says(), '', 'today every table and column is accounted for');
    $pdo->exec('CREATE TABLE zz_orphan_notes (id INT PRIMARY KEY, body TEXT)');
    $pdo->exec('ALTER TABLE teams ADD COLUMN door_token VARCHAR(40) NULL');
    try {
        $msg = $says();
        ok(str_contains($msg, 'zz_orphan_notes') && str_contains($msg, 'cannot be tied to an organisation'), 'a table with no way to an organisation stops it');
        ok(str_contains($msg, 'teams.door_token') && str_contains($msg, 'looks like a secret'), 'a secret-looking column stops it');
        $dir = sys_get_temp_dir() . '/cc-export-' . bin2hex(random_bytes(4));
        $threw = false;
        try {
            ExportMap::run($a, $dir);
        } catch (RuntimeException) {
            $threw = true;
        }
        ok($threw && !glob("$dir/*.zip"), 'and no file is written');
        @rmdir($dir);
    } finally {
        $pdo->exec('DROP TABLE zz_orphan_notes');
        $pdo->exec('ALTER TABLE teams DROP COLUMN door_token');
    }
    // a child table needs no entry: it is found through its parent
    $pdo->exec('CREATE TABLE zz_team_notes (id INT AUTO_INCREMENT PRIMARY KEY, team_id BIGINT UNSIGNED NOT NULL, body TEXT, FOREIGN KEY (team_id) REFERENCES teams(id))');
    try {
        $plan = OrgExport::plan($pdo, $a, ExportMap::config($a));
        eq($plan['zz_team_notes']['how'], 'through teams');
    } finally {
        $pdo->exec('DROP TABLE zz_team_notes');
    }
});

test('export: text a spreadsheet would run as a formula is made safe in the spreadsheet file only', function () {
    eq(OrgExport::cell('=HYPERLINK("http://x")'), "'=HYPERLINK(\"http://x\")");
    eq(OrgExport::cell('@cmd'), "'@cmd");
    eq(OrgExport::cell('-12.5'), '-12.5', 'a number is left alone');
    eq(OrgExport::cell('+44 1234'), "'+44 1234");
    eq(OrgExport::cell(null), '');
    eq(OrgExport::cell('Fell in the lounge'), 'Fell in the lounge');
});
