<?php

/**
 * One side of the usd_to_coin race (see Modules\Wallet\Tests\Feature\UsdToCoinLedgerRaceTest). A real process, released by the barrier.
 *
 *   php usd_to_coin_race_worker.php <userId> <usd> <coins> <ref>   - prints DONE or the exception class
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['wallet.ledger_mode' => 'strict']);

[, $userId, $usd, $coins, $ref] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    $txn = Modules\Wallet\Services\Ledger\UsdToCoinLedger::record('user', (int) $userId, $usd, (int) $coins, '10000', 9000, 'self', 'race', $ref);
    echo 'DONE ' . $txn . "\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
