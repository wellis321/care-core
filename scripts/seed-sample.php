<?php
declare(strict_types=1);

/**
 * Put a small set of INVENTED teams, staff and people supported into an organisation, so a new installation can be tried
 * before any real record goes in. Every team is named "(sample)" and every email ends @sample.invalid (an address that can
 * never receive mail). No logins are made. It refuses if the organisation already has any people, so it cannot be mixed
 * into real records.   php scripts/seed-sample.php <organisation-slug>
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Actor;
use App\Core\Database as DB;
use App\Modules\Care\CareRepo;
use App\Modules\People\PersonRepo;
use App\Modules\Staff\Lifecycle;
use App\Modules\Teams\AssignmentRepo;
use App\Modules\Teams\TeamRepo;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$org = DB::one('SELECT * FROM organisations WHERE slug = ?', [(string) ($argv[1] ?? '')]);
if (!$org) {
    fwrite(STDERR, "Usage: php scripts/seed-sample.php <organisation-slug>\n");
    exit(1);
}
$id = (int) $org['id'];
if ((int) DB::value('SELECT COUNT(*) FROM persons WHERE organisation_id = ?', [$id]) > 0 || (int) DB::value('SELECT COUNT(*) FROM teams WHERE organisation_id = ?', [$id]) > 0) {
    fwrite(STDERR, "\"{$org['name']}\" already has people or teams: sample records are only for an empty organisation.\n");
    exit(1);
}
$a = Actor::system('sample data');
$staff = [
    'Rowan House (sample)' => [['Morag', 'Sinclair', 'Service Manager'], ['Callum', 'Fraser', 'Senior Support Worker'], ['Aisha', 'Khan', 'Support Worker'], ['Tomasz', 'Nowak', 'Night Support Worker']],
    'Birch Lodge (sample)' => [['Eilidh', 'Paterson', 'Service Manager'], ['Darren', 'Boyle', 'Support Worker'], ['Grace', 'Okafor', 'Support Worker']],
];
$supported = [
    'Rowan House (sample)' => [['Agnes', 'Murray'], ['Hamish', 'Reid'], ['Dorothy', 'Kerr'], ['Walter', 'Gunn'], ['Isobel', 'Laird']],
    'Birch Lodge (sample)' => [['Callan', 'Brodie'], ['Jean', 'Thomson'], ['Archie', 'Mackay']],
];
$n = ['teams' => 0, 'staff' => 0, 'supported' => 0];
DB::transaction(function () use ($id, $a, $staff, $supported, &$n) {
    foreach ($staff as $teamName => $people) {
        $team = TeamRepo::create($id, ['name' => $teamName, 'parent_team_id' => null, 'staff_only' => false], $a)['id'];
        $n['teams']++;
        foreach ($people as [$first, $last, $job]) {
            Lifecycle::join($id, ['first_name' => $first, 'last_name' => $last, 'email' => strtolower("$first.$last") . '@sample.invalid', 'job_title' => $job, 'start_date' => '2025-01-06', 'team_id' => $team], $a);
            $n['staff']++;
        }
        foreach ($supported[$teamName] as [$first, $last]) {
            $p = PersonRepo::create($id, ['first_name' => $first, 'last_name' => $last], $a);
            CareRepo::startSupport($id, $p['id'], ['start_date' => '2025-02-03'], $a);
            AssignmentRepo::assign($id, $team, $p['id'], 'Service user', false, '2025-02-03', $a);
            $n['supported']++;
        }
    }
});
echo "Added to \"{$org['name']}\": {$n['teams']} sample teams, {$n['staff']} invented staff, {$n['supported']} invented people supported. No logins were made.\n";
