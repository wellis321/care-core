<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Everything one organisation holds here, in one zip it can open: a spreadsheet file (CSV) and an exact file (JSON) for every table, its uploaded files,
 * a plain README and a manifest with a checksum for every entry.
 *
 * THE SAME FILE is kept in Care Core, Incident Core and Policy Core: change all three together. What differs per product is the map in ExportMap.
 *
 * It reads the database's own structure, so a table added later is exported without anyone remembering to add it, and it REFUSES TO RUN when
 *   - a table cannot be tied to an organisation and is not on the product's "left out" list, or
 *   - a column looks like a secret (see SUSPECT) and the map does not say whether to keep it or leave it out.
 * That is deliberate: an export that quietly misses a table, or quietly hands over a password hash, is worse than one that stops.
 *
 * Rows are tied to the organisation by their organisation column, or by following foreign keys to a table that has one.
 */
final class OrgExport
{
    public const SUSPECT = '/password|hash|secret|sealed|token|_enc$/i';

    /**
     * Work out what would be exported, without writing anything.
     *
     * @param array<string,mixed> $cfg see ExportMap
     * @return array<string,array{where:string,how:string,columns:list<string>,left_out:array<string,string>,order:string}>
     */
    public static function plan(PDO $pdo, int $org, array $cfg): array
    {
        $orgTable = (string) ($cfg['org_table'] ?? 'organisations');
        $orgCol = (string) ($cfg['org_column'] ?? 'organisation_id');
        $skip = (array) ($cfg['leave_out_tables'] ?? []);
        $colsOut = (array) ($cfg['leave_out_columns'] ?? []);
        $keep = array_flip((array) ($cfg['keep_columns'] ?? []));

        $tables = array_column($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM), 0);
        sort($tables);
        $cols = [];
        foreach ($tables as $t) {
            $cols[$t] = $pdo->query('SHOW COLUMNS FROM `' . $t . '`')->fetchAll(PDO::FETCH_ASSOC);
        }
        $fks = [];
        $q = $pdo->query('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc FROM information_schema.KEY_COLUMN_USAGE
                          WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME, ORDINAL_POSITION');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fks[$r['t']][] = $r;
        }
        $nullable = static function (string $t, string $c) use ($cols): bool {
            foreach ($cols[$t] as $col) {
                if ($col['Field'] === $c) {
                    return strtoupper((string) $col['Null']) === 'YES';
                }
            }
            return true;
        };
        $has = static fn(string $t, string $c): bool => in_array($c, array_column($cols[$t] ?? [], 'Field'), true);

        $scope = static function (string $t, array $seen) use (&$scope, $org, $orgTable, $orgCol, $fks, $has, $nullable, $skip, $cols): ?array {
            if ($t === $orgTable) {
                return ['`id` = ' . $org, 'the organisation itself'];
            }
            if ($has($t, $orgCol)) {
                return ['`' . $orgCol . '` = ' . $org, 'its organisation column'];
            }
            $sure = null;
            $maybe = [];
            foreach ($fks[$t] ?? [] as $fk) {
                $p = (string) $fk['rt'];
                if ($p === $t || in_array($p, $seen, true) || isset($skip[$p]) || !isset($cols[$p])) {
                    continue;
                }
                $sub = $scope($p, [...$seen, $t]);
                if ($sub === null) {
                    continue;
                }
                $route = ['`' . $fk['c'] . '` IN (SELECT `' . $fk['rc'] . '` FROM `' . $p . '` WHERE ' . $sub[0] . ')', 'through ' . $p];
                if (!$nullable($t, (string) $fk['c'])) {
                    $sure ??= $route;
                } else {
                    $maybe[] = $route;
                }
            }
            if ($sure !== null) {
                return $sure;
            }
            if ($maybe) {
                return ['(' . implode(' OR ', array_column($maybe, 0)) . ')', implode(' or ', array_unique(array_column($maybe, 1)))];
            }
            return null;
        };

        $plan = [];
        $problems = [];
        foreach ($tables as $t) {
            if (isset($skip[$t])) {
                continue;
            }
            // A table with no organisation column and no foreign key can be given its own rule in the map: ['table' => [SQL with {org}, how it is found]].
            $s = isset($cfg['where'][$t]) ? [str_replace('{org}', (string) $org, (string) $cfg['where'][$t][0]), (string) $cfg['where'][$t][1]] : $scope($t, []);
            if ($s === null) {
                $problems[] = "table `$t` cannot be tied to an organisation and is not on the left-out list";
                continue;
            }
            $use = [];
            $out = [];
            $pk = [];
            foreach ($cols[$t] as $c) {
                $name = (string) $c['Field'];
                $id = $t . '.' . $name;
                if (isset($colsOut[$id])) {
                    $out[$name] = (string) $colsOut[$id];
                    continue;
                }
                if (preg_match(self::SUSPECT, $name) && !isset($keep[$id])) {
                    $problems[] = "column `$id` looks like a secret: say whether to keep it or leave it out";
                    continue;
                }
                $use[] = $name;
                if (($c['Key'] ?? '') === 'PRI') {
                    $pk[] = '`' . $name . '`';
                }
            }
            $plan[$t] = ['where' => $s[0], 'how' => $s[1], 'columns' => $use, 'left_out' => $out, 'order' => $pk ? implode(', ', $pk) : '1'];
        }
        if ($problems) {
            throw new RuntimeException("The export cannot run until its map is brought up to date:\n - " . implode("\n - ", $problems));
        }
        return $plan;
    }

    /**
     * Write the zip. Returns the manifest (also inside the zip as manifest.json).
     *
     * @param array<string,mixed> $cfg see ExportMap
     * @return array<string,mixed>
     */
    public static function write(PDO $pdo, int $org, string $zipPath, array $cfg, ?string $password = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The zip extension is needed to write an export.');
        }
        if (file_exists($zipPath)) {
            throw new RuntimeException("$zipPath already exists.");
        }
        $plan = self::plan($pdo, $org, $cfg);
        $orgTable = (string) ($cfg['org_table'] ?? 'organisations');
        $orgRow = $pdo->query('SELECT * FROM `' . $orgTable . '` WHERE `id` = ' . $org)->fetch(PDO::FETCH_ASSOC);
        if (!$orgRow) {
            throw new RuntimeException('No such organisation.');
        }
        $tmp = sys_get_temp_dir() . '/orgexport-' . bin2hex(random_bytes(8));
        if (!mkdir($tmp, 0700, true)) {
            throw new RuntimeException('Could not make a working folder.');
        }
        $entries = [];      // name in the zip => path on disk
        $man = [
            'product' => (string) ($cfg['product'] ?? ''),
            'organisation' => ['name' => (string) ($orgRow['name'] ?? ''), 'slug' => (string) ($orgRow['slug'] ?? '')],
            'created_utc' => gmdate('c'),
            'tables' => [],
            'tables_left_out' => (object) array_intersect_key((array) ($cfg['leave_out_tables'] ?? []), array_flip(self::tables($pdo))),
            'uploaded_files' => ['count' => 0, 'bytes' => 0],
            'checksums_sha256' => [],
        ];
        try {
            foreach ($plan as $t => $p) {
                $csvPath = "$tmp/$t.csv";
                $jsonPath = "$tmp/$t.json";
                $csv = fopen($csvPath, 'wb');
                $json = fopen($jsonPath, 'wb');
                fwrite($csv, "\xEF\xBB\xBF");
                fputcsv($csv, $p['columns'], ',', '"', '');
                fwrite($json, '[');
                $list = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $p['columns']));
                $st = $pdo->query("SELECT $list FROM `$t` WHERE {$p['where']} ORDER BY {$p['order']}");
                $n = 0;
                $held = 0;
                $fn = $cfg['rows'][$t] ?? null;
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    if ($fn !== null) {
                        $row = $fn($row);
                        if ($row === null) {
                            $held++;
                            continue;
                        }
                    }
                    fputcsv($csv, array_map([self::class, 'cell'], array_values($row)), ',', '"', '');
                    fwrite($json, ($n ? ",\n" : "\n") . json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
                    $n++;
                }
                fwrite($json, "\n]\n");
                fclose($csv);
                fclose($json);
                $entries["spreadsheets/$t.csv"] = $csvPath;
                $entries["exact/$t.json"] = $jsonPath;
                $man['tables'][$t] = ['rows' => $n, 'found_by' => $p['how']];
                if ($p['left_out']) {
                    $man['tables'][$t]['columns_left_out'] = $p['left_out'];
                }
                if ($held) {
                    $man['tables'][$t]['rows_left_out'] = ['count' => $held, 'why' => (string) ($cfg['rows_why'][$t] ?? 'they hold a secret')];
                }
            }
            $dir = isset($cfg['files_dir']) ? rtrim((string) $cfg['files_dir'], '/') : '';
            if ($dir !== '' && is_dir($dir)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if (!$f->isFile() || $f->isLink()) {
                        continue;
                    }
                    $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
                    $entries['files/' . $rel] = $f->getPathname();
                    $man['uploaded_files']['count']++;
                    $man['uploaded_files']['bytes'] += $f->getSize();
                }
            }
            ksort($entries);
            foreach ($entries as $name => $path) {
                $man['checksums_sha256'][$name] = hash_file('sha256', $path);
            }
            file_put_contents("$tmp/README.txt", self::readme($man, $cfg, $password !== null));
            file_put_contents("$tmp/manifest.json", json_encode($man, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            $entries = ['README.txt' => "$tmp/README.txt", 'manifest.json' => "$tmp/manifest.json"] + $entries;

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException("Could not write $zipPath.");
            }
            if ($password !== null) {
                if ($password === '' || !defined('ZipArchive::EM_AES_256')) {
                    $zip->close();
                    throw new RuntimeException($password === '' ? 'The password is empty.' : 'This server cannot write a password-protected zip.');
                }
                $zip->setPassword($password);
            }
            foreach ($entries as $name => $path) {
                if (!$zip->addFile($path, $name) || ($password !== null && !$zip->setEncryptionName($name, ZipArchive::EM_AES_256))) {
                    $zip->close();
                    throw new RuntimeException("Could not add $name to the export.");
                }
            }
            if (!$zip->close()) {
                throw new RuntimeException("Could not finish writing $zipPath.");
            }
            @chmod($zipPath, 0600);
            // Read it back: an export nobody has opened is a guess.
            $check = new ZipArchive();
            if ($check->open($zipPath) !== true || $check->numFiles !== count($entries)) {
                throw new RuntimeException('The export was written but could not be read back.');
            }
            $check->close();
        } catch (\Throwable $e) {
            @unlink($zipPath);
            throw $e;
        } finally {
            foreach (glob("$tmp/*") ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
        $man['file'] = $zipPath;
        $man['bytes'] = filesize($zipPath);
        $man['password_protected'] = $password !== null;
        return $man;
    }

    /** @return list<string> */
    private static function tables(PDO $pdo): array
    {
        return array_column($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM), 0);
    }

    /** A spreadsheet runs a cell that starts with = + - or @ as a formula. Text like that gets a leading apostrophe in the CSV only; the exact file is untouched. */
    public static function cell(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        $s = (string) $v;
        return ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false && !is_numeric($s)) ? "'" . $s : $s;
    }

    /** @param array<string,mixed> $man @param array<string,mixed> $cfg */
    private static function readme(array $man, array $cfg, bool $locked): string
    {
        $rows = array_sum(array_column($man['tables'], 'rows'));
        $out = [];
        $out[] = strtoupper((string) $man['product']) . ': EVERYTHING HELD FOR ' . strtoupper((string) $man['organisation']['name']);
        $out[] = 'Written ' . gmdate('j F Y \a\t H:i', strtotime((string) $man['created_utc'])) . ' UTC.';
        $out[] = '';
        $out[] = 'THIS FILE HOLDS PERSONAL INFORMATION. Keep it as carefully as the records themselves.';
        foreach ((array) ($cfg['readme_warnings'] ?? []) as $w) {
            $out[] = (string) $w;
        }
        $out[] = '';
        $out[] = 'WHAT IS HERE';
        $out[] = '  spreadsheets/   One file for each kind of record, to open in Excel, Numbers or any spreadsheet program.';
        $out[] = '                  ' . count($man['tables']) . ' files, ' . number_format($rows) . ' rows in all. Times are in UTC.';
        $out[] = '  exact/          The same records again, exactly as held (JSON), for loading into another system.';
        $out[] = '  files/          ' . number_format($man['uploaded_files']['count']) . ' uploaded file' . ($man['uploaded_files']['count'] === 1 ? '' : 's') . ', under the names the system stores them by. The spreadsheets say which record each belongs to.';
        $out[] = '  manifest.json   The count of rows in every file, how each was found, what was left out, and a checksum for every file.';
        $out[] = '';
        $out[] = 'In the spreadsheets only, text that begins with = + - or @ has an apostrophe put in front, so a spreadsheet program does not run it as a formula.';
        $out[] = '';
        $out[] = 'WHAT IS LEFT OUT, AND WHY';
        $out[] = 'Nothing that is a record of your organisation is left out. These are, because they are secrets or belong to the running of the service:';
        foreach ((array) $man['tables_left_out'] as $t => $why) {
            $out[] = "  - $t: $why";
        }
        foreach ($man['tables'] as $t => $info) {
            foreach ($info['columns_left_out'] ?? [] as $c => $why) {
                $out[] = "  - $t.$c: $why";
            }
            if (isset($info['rows_left_out'])) {
                $out[] = "  - $t: {$info['rows_left_out']['count']} row(s), because {$info['rows_left_out']['why']}";
            }
        }
        $out[] = '';
        $out[] = $locked ? 'Every file in this zip is locked with the password you were given separately.' : 'This zip is NOT password-protected.';
        return implode("\r\n", $out) . "\r\n";
    }
}
