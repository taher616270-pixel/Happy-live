<?php

// Worker for CreditCoinsCallRaceTest: one PHP PROCESS that waits at the gate, then asks the feature call wallet.credit_coins.
//   php credit_coins_call_race_worker.php <userId> <coins>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $coins] = $argv;

Tests\Support\TwoProcessRace::arrive();

try {
    echo App\Support\FeatureCalls::call('wallet.credit_coins', 'NOT REGISTERED', (int) $userId, (int) $coins, 'gift-ranking') . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
