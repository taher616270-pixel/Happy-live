<?php

// Worker for WalletServiceTransferRaceTest: one PHP PROCESS that waits at the gate, then runs one WalletService::transfer.
//   php wallet_transfer_race_worker.php <fromUserId> <toUserId> <amount>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $from, $to, $amount] = $argv;
$service = app(Modules\Wallet\Services\WalletService::class);

Tests\Support\TwoProcessRace::arrive();

$r = $service->transfer((int) $from, (int) $to, (float) $amount);
echo ($r['status'] === 'success' ? 'OK' : 'REFUSED') . "\n";
