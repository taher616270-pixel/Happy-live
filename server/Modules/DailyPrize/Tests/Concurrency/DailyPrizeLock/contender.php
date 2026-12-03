<?php
/**
 * The real, unmodified receive_daily_prize() call, run against a row another
 * connection (holder.php) is already holding a FOR UPDATE lock on
 * (voice-room/meow-live-backend#316).
 *
 * Usage: php contender.php <database> <userId>
 *
 * Prints exactly one line: "DONE <elapsedMillis> <json response>". The
 * orchestrator measures wall-clock time around the WHOLE process (proc_open
 * start to proc_close), which already includes PHP boot - this script prints
 * its OWN internal elapsed time (measured after boot, around the call only)
 * so the assertion is not diluted by however long booting this process takes
 * on a loaded machine.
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

[$database, $userId] = array_slice($argv, 1);

config([
    'database.connections.mysql.database' => $database,
    'queue.default' => 'sync',
    'cache.default' => 'array',
]);
Illuminate\Support\Facades\DB::purge('mysql');

// dailyGiftsCount() reads App\Facades\RedisService (a real Redis TCP
// connection), never App\Facades\Cache - 'cache.default' => 'array' above
// does not touch it. No Redis server is guaranteed reachable from this
// child process, and this probe is about the row lock, not Redis - swap it
// for the same fixed-count fake DailyPrizeClaimWindowTest already uses.
App\Facades\RedisService::swap(new class {
    public function get($key)
    {
        return $key === 'daily-gift-count' ? 1 : null;
    }

    public function __call($name, $arguments)
    {
        return null;
    }
});

$user = App\Models\User::find((int) $userId);
if (! $user) {
    fwrite(STDERR, "user {$userId} not found\n");
    exit(2);
}

Illuminate\Support\Facades\Auth::setUser($user);

$start = microtime(true);

try {
    $response = app(Modules\DailyPrize\Http\Controllers\Api\DailyGiftController::class)->receive_daily_prize();
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

$elapsedMs = (int) round((microtime(true) - $start) * 1000);

fwrite(STDOUT, 'DONE ' . $elapsedMs . ' ' . $response->getContent() . "\n");
exit(0);
