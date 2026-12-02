<?php
declare(strict_types=1);

use App\Core\Database as DB;

/** A PDOException carrying a driver error code. */
function refusedConnection(int $code): PDOException
{
    $e = new PDOException('Operation not permitted');
    (new ReflectionProperty(Exception::class, 'code'))->setValue($e, $code);
    return $e;
}

// The shared host now and then refuses a database connection ("2002 Operation not permitted") and accepts the next one a moment later: that must not fail a sign-in or a message to another product.
test('busy host: a refused database connection is tried again, given up on in the end, and a wrong password fails at once', function () {
    $tries = 0;
    eq(DB::connect(static function () use (&$tries) { if (++$tries < 3) { throw refusedConnection(2002); } return 'connected'; }, [1, 1, 1]), 'connected');
    eq($tries, 3, 'tried until it worked');
    $tries = 0; $gaveUp = false;
    try { DB::connect(static function () use (&$tries) { $tries++; throw refusedConnection(2002); }, [1, 1]); } catch (PDOException) { $gaveUp = true; }
    ok($gaveUp && $tries === 3, 'given up on after the waits run out');
    $tries = 0; $atOnce = false;
    try { DB::connect(static function () use (&$tries) { $tries++; throw refusedConnection(1045); }, [1, 1]); } catch (PDOException) { $atOnce = true; }
    ok($atOnce && $tries === 1, 'any other error fails at once');
});
