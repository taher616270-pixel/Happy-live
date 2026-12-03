<?php

// Worker for CoinDebitRaceTest (WLT-2): one PHP PROCESS that waits at the gate, then runs one CoinDebit::charge.
//   php coin_debit_race_worker.php <userId> <coins> <key>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $coins, $key] = $argv;
$user = App\Models\User::findOrFail((int) $userId);

Tests\Support\TwoProcessRace::arrive();

try {
    $r = Illuminate\Support\Facades\DB::transaction(
        fn () => Modules\Wallet\Services\Ledger\CoinDebit::charge($user, (int) $coins, Modules\Wallet\Enum\UserCoinLogType::FAMILY, $key)
    );
    echo ($r->replayed ? 'REPLAYED' : 'CHARGED') . ' ' . $r->balanceAfter . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
