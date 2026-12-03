<?php

// Worker for ChargeCoinsCallRaceTest: one PHP PROCESS that waits at the gate, then asks the feature call wallet.charge_coins.
//   php charge_coins_call_race_worker.php <userId> <coins> <key>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $coins, $key] = $argv;

Tests\Support\TwoProcessRace::arrive();

try {
    $r = App\Support\FeatureCalls::call('wallet.charge_coins', 'NOT REGISTERED', (int) $userId, (int) $coins, 'packs', $key);
    echo $r === null ? 'SHORT' : ($r['replayed'] ? 'REPLAYED ' : 'CHARGED ') . $r['balance'];
    echo "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
