<?php
declare(strict_types=1);

use App\Core\Actor;
use App\Core\Database as DB;
use App\Core\Session;
use App\Modules\Staff\Lifecycle;

/** An actor who is a signed-in user with this role. */
function acting_as(int $org, string $role): Actor
{
    $s = Fx::staff($org, ucfirst($role), 'Actor' . bin2hex(random_bytes(3)), ['create_login' => true, 'login_role' => $role]);
    $u = DB::one('SELECT id, email FROM users WHERE person_id = ?', [$s['person_id']]);
    return Actor::user((int) $u['id'], $u['email']);
}

function starter(array $extra): array
{
    $n = bin2hex(random_bytes(4));
    return $extra + ['first_name' => 'New', 'last_name' => 'Starter' . $n, 'email' => "new$n@example.test", 'job_title' => 'Support Worker', 'start_date' => '2025-03-03', 'create_login' => true];
}

test('access: a manager can add a starter with a staff login, but not a manager or administrator one', function () {
    $org = Fx::org();
    $manager = acting_as($org, 'manager');
    $r = Lifecycle::join($org, starter(['login_role' => 'staff']), $manager);
    eq(DB::value('SELECT role FROM users WHERE person_id = ?', [$r['person_id']]), 'staff');
    $before = Fx::count('persons');
    throws(fn() => Lifecycle::join($org, starter(['login_role' => 'admin']), $manager), 'Only an administrator');
    throws(fn() => Lifecycle::join($org, starter(['login_role' => 'manager']), $manager), 'Only an administrator');
    eq(Fx::count('persons'), $before, 'nothing was written');
});

test('access: an administrator can give any role', function () {
    $org = Fx::org();
    $r = Lifecycle::join($org, starter(['login_role' => 'admin']), acting_as($org, 'admin'));
    eq(DB::value('SELECT role FROM users WHERE person_id = ?', [$r['person_id']]), 'admin');
});

test('access: a manager rehiring a former administrator does not bring the old powers back', function () {
    $org = Fx::org();
    $manager = acting_as($org, 'manager');
    $old = Fx::staff($org, 'Former', 'Admin', ['create_login' => true, 'login_role' => 'admin']);
    Lifecycle::leave($org, $old['employment_id'], '2025-06-30', 'Resigned', Fx::actor());
    $uuid = DB::value('SELECT uuid FROM persons WHERE id = ?', [$old['person_id']]);
    Lifecycle::join($org, ['person_uuid' => $uuid, 'job_title' => 'Support Worker', 'start_date' => '2025-09-01', 'create_login' => true], $manager);
    eq(DB::value('SELECT role FROM users WHERE person_id = ?', [$old['person_id']]), 'staff');
});

test('access: a session ends after two idle hours, or twelve hours however busy', function () {
    $now = time();
    $_SESSION = ['user_id' => 1, 'auth_time' => $now - 3600, 'seen' => $now - 60];
    Session::expire($now);
    ok(isset($_SESSION['user_id']), 'a busy session carries on');
    $_SESSION = ['user_id' => 1, 'auth_time' => $now - 9000, 'seen' => $now - Session::IDLE - 1];
    Session::expire($now);
    ok(!isset($_SESSION['user_id']), 'idle session ended');
    $_SESSION = ['user_id' => 1, 'auth_time' => $now - Session::ABSOLUTE - 1, 'seen' => $now - 5];
    Session::expire($now);
    ok(!isset($_SESSION['user_id']), 'old session ended');
    $_SESSION = [];
});
