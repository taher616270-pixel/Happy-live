<?php

/**
 * One side of the feature movement rollback race (see Modules\Wallet\Tests\Feature\CoinLedgerFeatureRollbackRaceTest).
 *
 *   php coin_ledger_feature_rollback_worker.php holder|waiter|waiter_tx <account> <key> <dir> <n>
 *
 * holder: opens a transaction, records the movement, says it holds the key (dir/held) and rolls back when dir/release appears.
 * waiter: waits for dir/held, says it started (dir/started<n>) and records the same movement in its own transaction.
 * Prints ROLLED, or DONE <txn id>, or EXC <exception class> <message>.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['wallet.ledger_mode' => 'strict']);

[, $mode, $account, $key, $dir, $n] = $argv;
$wait = function (string $file): void {
    $until = microtime(true) + 60;
    while (! file_exists($file) && microtime(true) < $until) {
        usleep(20_000);
    }
};
$record = fn () => Modules\Wallet\Services\Ledger\CoinLedger::recordFeature('rollback_feature', $account, 500, 'mint_free', 'mint:rollback_feed', 'rollback', $key);

try {
    if ($mode === 'holder') {
        Illuminate\Support\Facades\DB::beginTransaction();
        $record();
        touch($dir . '/held');
        $wait($dir . '/release');
        Illuminate\Support\Facades\DB::rollBack();
        echo "ROLLED\n";
    } else {
        $wait($dir . '/held');
        touch($dir . '/started' . $n);
        // waiter: the call owns its transaction (it runs again after a deadlock); waiter_tx: the caller holds one and runs the whole of it again (Laravel attempts)
        echo 'DONE ' . ($mode === 'waiter_tx' ? Illuminate\Support\Facades\DB::transaction($record, 6) : $record()) . "\n";
    }
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 160) . "\n";
}
