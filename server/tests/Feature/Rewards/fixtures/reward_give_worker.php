<?php

/**
 * One payer of RewardEngineConcurrencyTest, in its own process, released by a shared file lock so that many of them give the same named reward
 * at the same instant. The kind it pays adds one coin to the user, so the balance counts the grants that really happened.
 *
 * argv: <expected database> <lockfile> <json {user, key}>
 * Prints one JSON line: granted, reason (or exception).
 */
ini_set('display_errors', 'stderr');

use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Rewards\Support\ProbeKind;

[, $expectedDatabase, $lockfile, $json] = $argv;
$a = json_decode($json, true);

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== $expectedDatabase) {
    fwrite(STDERR, 'refusing: not the test database' . PHP_EOL);
    exit(2);
}
DB::statement('SET SESSION innodb_lock_wait_timeout = 20');

$out = [];
try {
    // the engine pays only on a surface somebody registered: the one this worker pays on, as the test registers it in its own process
    $surfaces = app(\App\Rewards\RewardSurfaces::class);
    $surfaces->has('unit') || $surfaces->register('unit', owner: 'qa_surface');
    app(RewardKinds::class)->register(new ProbeKind('probe'));
    $fh = fopen($lockfile, 'r');
    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);
    flock($fh, LOCK_SH); // blocks until the parent lets go of its exclusive lock

    $result = app(Rewards::class)->give('unit', (int) $a['user'], [new RewardItem('probe', 7, null, 1)], new RewardContext(key: $a['key']));
    $o = $result->outcomes()[0];
    $out['granted'] = $o->isGranted();
    $out['reason'] = $o->reason()?->value;
} catch (\Throwable $e) {
    $out['exception'] = get_class($e) . ': ' . substr($e->getMessage(), 0, 200);
}

echo json_encode($out) . PHP_EOL;
