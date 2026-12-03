<?php

/**
 * One side of the feature movement race (see Modules\Wallet\Tests\Feature\CoinLedgerFeatureRaceTest). A real process, released by the barrier.
 *
 *   php coin_ledger_feature_race_worker.php <account> <key>   - prints DONE <txn id> or EXC <exception class> <message>
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['wallet.ledger_mode' => 'strict']);

[, $account, $key] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    $txn = Modules\Wallet\Services\Ledger\CoinLedger::recordFeature('race_feature', $account, 500, 'mint_free', 'mint:race_feed', 'race', $key);
    echo 'DONE ' . $txn . "\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
