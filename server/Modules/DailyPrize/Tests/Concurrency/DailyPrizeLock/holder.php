<?php
/**
 * Holds daily_gift_counts' row lock for a fixed window, then commits a claim
 * as if another request's receive_daily_prize() had just landed
 * (voice-room/meow-live-backend#316, Mariam's review: prove the
 * lockForUpdate() with a real second MySQL connection, not a mutated request
 * that degrades to sequential).
 *
 * Usage: php holder.php <database> <userId> <dayCount> <holdSeconds>
 *
 * A real OS process, not a second Eloquent connection in the same script:
 * InnoDB row locks only block a genuinely separate connection - a second
 * query on the SAME connection never contends with its own uncommitted work.
 * pcntl_fork does not exist on Windows, so proc_open is the mechanism, same
 * as tests/Concurrency/UnitTargetPayout.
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

[$database, $userId, $dayCount, $holdSeconds] = array_slice($argv, 1);

config([
    'database.connections.mysql.database' => $database,
    'cache.default' => 'array',
]);
Illuminate\Support\Facades\DB::purge('mysql');

try {
    Illuminate\Support\Facades\DB::transaction(function () use ($userId, $dayCount, $holdSeconds) {
        // Exactly what DailyGiftController::receive_daily_prize() does before
        // granting: lock the row (a genuine SELECT ... FOR UPDATE).
        Illuminate\Support\Facades\DB::table('daily_gift_counts')
            ->where('user_id', (int) $userId)
            ->lockForUpdate()
            ->first();

        // The contender must see this line before it is allowed to start -
        // it is the only proof the lock is actually held right now, not
        // "probably held by the time the contender gets around to it".
        fwrite(STDOUT, "HOLDING\n");
        fflush(STDOUT);

        sleep((int) $holdSeconds);

        // Commit a claim, exactly like a real receive_daily_prize() success
        // would - the contender arriving after this must find last_active
        // already fresh and refuse, not double-grant.
        Illuminate\Support\Facades\DB::table('daily_gift_counts')
            ->where('user_id', (int) $userId)
            ->update([
                'day_count' => (int) $dayCount,
                'last_active' => now(),
                'updated_at' => now(),
            ]);
    });
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "COMMITTED\n");
exit(0);
