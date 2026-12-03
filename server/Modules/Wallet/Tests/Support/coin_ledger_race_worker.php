<?php

// Worker for CoinLedgerRaceTest: one PHP PROCESS that waits at the gate, then runs one keyed CoinCredit::credit.
//   php coin_ledger_race_worker.php <userId> <coins> <key>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $coins, $key] = $argv;
$user = App\Models\User::findOrFail((int) $userId);

Tests\Support\TwoProcessRace::arrive();

try {
    $r = Modules\Wallet\Services\Ledger\CoinCredit::creditWithReceipt($user, (int) $coins, Modules\Wallet\Enum\UserCoinLogType::ADMIN_REWARD, null, $key);
    echo ($r->replayed ? 'REPLAY' : 'DONE') . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
