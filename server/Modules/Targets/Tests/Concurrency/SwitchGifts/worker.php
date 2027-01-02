<?php
/**
 * One gift landing while the target system is being switched tiered -> unit
 * (switch carry).
 *
 * Usage: php worker.php <database> <userId> <agencyId> <diamonds> <startAtMicro> <spreadMicro>
 *
 * The same two steps a real gift takes, in the same order, in its own OS
 * process and its own connection:
 *   1. the monthly bucket is booked (incrementMonthlyDiamond, in the gift's
 *      transaction), dated by the instant the gift was SENT;
 *   2. after commit, EloquentUnitTargets::accrueGift reads the system, and
 *      only if it is unit dispatches the accrual with the epoch it read.
 * A queue redelivers: the accrual is then handled a SECOND time under the
 * same key, which must be a no-op whatever side of the switch it fell on.
 *
 * stdout, one line: "OK <json>" - a positive confirmation, because an exit
 * code of 0 is not proof a gift was booked.
 */
$_SERVER['CACHE_DRIVER'] = $_ENV['CACHE_DRIVER'] = 'array';
$_SERVER['CACHE_STORE'] = $_ENV['CACHE_STORE'] = 'array';
putenv('CACHE_DRIVER=array');
putenv('CACHE_STORE=array');

require __DIR__ . '/../../../../../vendor/autoload.php';

try {
    $app = require __DIR__ . '/../../../../../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
} catch (Throwable $e) {
    fwrite(STDERR, 'BOOT FAILED: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
}

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, 'UNCAUGHT: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
});

[$database, $userId, $agencyId, $diamonds, $startAt, $spread] = array_slice($argv, 1);

config([
    'database.connections.mysql.database' => $database,
    'queue.default' => 'sync',
    'cache.default' => 'array',
]);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\Cache::forever('host_agency', 1);

// Everyone aims at the same window: boot time differs by a second between
// processes, so the gift is released at a wall-clock instant the parent chose,
// plus a small random spread.
$release = (int) $startAt + random_int(0, (int) $spread);
while ((int) (microtime(true) * 1000000) < $release) {
    usleep(200);
}

$sentAt = time();

try {
    incrementMonthlyDiamond((int) $userId, (int) $diamonds, $sentAt, (int) $agencyId);

    // between the gift's commit and its afterCommit callback
    usleep(random_int(0, 4000));

    $ledger = app(Modules\Targets\Services\Earnings\UnitTargetLedger::class);
    $accrued = false;

    if (Modules\Targets\Services\Earnings\UnitTargetSystem::isUnit()) {
        $epoch = Modules\Targets\Services\Earnings\UnitTargetLedger::currentEpoch();
        $key = 'switch-gift-' . getmypid() . '-' . bin2hex(random_bytes(8));

        // delivered, then delivered again
        for ($delivery = 0; $delivery < 2; $delivery++) {
            $ledger->accrue(
                (int) $userId,
                (int) $agencyId,
                (int) $diamonds,
                $epoch,
                Modules\Targets\Services\Earnings\UnitTargetLedger::SOURCE_GIFT,
                null,
                $key,
                $sentAt
            );
        }

        $accrued = true;
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, 'OK ' . json_encode([
    'user_id' => (int) $userId,
    'diamonds' => (int) $diamonds,
    'sent_at' => $sentAt,
    'saw_unit' => $accrued,
]) . "\n");

exit(0);
