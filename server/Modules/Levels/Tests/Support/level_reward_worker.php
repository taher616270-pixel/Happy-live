<?php

/**
 * A queue worker in miniature, for LevelRewardsRaceTest: boots the app in its own process, shares a file cache with the other
 * worker (so the lock is real), gives vip / ware rewards through a granter that takes its time and records every grant in a file, then
 * runs one level-reward job.
 *
 * argv: <job class> <user id> <level> <interval type> <cache dir> <grants log> <pause ms>
 */

[, $jobClass, $userId, $level, $type, $cacheDir, $grantsLog, $pauseMs] = $argv;

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['cache.default' => 'file', 'cache.stores.file.path' => $cacheDir, 'cache.stores.file.lock_path' => $cacheDir]);
Illuminate\Support\Facades\Cache::purge('file');

Modules\Levels\Tests\Support\LevelRewardKinds::bind($app, function (string $kind, int $userId) use ($grantsLog, $pauseMs) {
    usleep((int) $pauseMs * 1000);
    file_put_contents($grantsLog, $kind . ':' . $userId . ':' . getmypid() . "\n", FILE_APPEND | LOCK_EX);

    return App\Services\Rewards\GrantOutcome::granted();
}, 'vip', 'ware');

try {
    (new $jobClass((int) $userId, (int) $level, (int) $type))->handle();
    echo "done\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage() . "\n";
    exit(1);
}
