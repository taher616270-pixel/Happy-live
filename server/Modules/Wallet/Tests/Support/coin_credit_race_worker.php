<?php

// Worker for CoinCreditRaceTest (#623): one PHP PROCESS that waits at the gate, then runs one CoinCredit::credit.
//   php coin_credit_race_worker.php <userId> <coins>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $coins] = $argv;
$user = App\Models\User::findOrFail((int) $userId);

Tests\Support\TwoProcessRace::arrive();

try {
    echo Modules\Wallet\Services\Ledger\CoinCredit::credit($user, (int) $coins, Modules\Wallet\Enum\UserCoinLogType::ADMIN_REWARD) . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
