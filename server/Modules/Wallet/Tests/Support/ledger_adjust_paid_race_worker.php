<?php

// Worker for LedgerAdjustPaidSerializesItselfTest (#603): one PHP PROCESS that waits at the gate, then calls the wallet's
// adjustPaid DIRECTLY (not through EarningsAction), so nothing but adjustPaid itself can stop a double payout.
//   php ledger_adjust_paid_race_worker.php <user|agency> <ownerId> <amount>
// Prints "ok" or the exception class as its last line.

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $kind, $ownerId, $amount] = $argv;

Tests\Support\TwoProcessRace::arrive();

try {
    if ($kind === 'agency') {
        Modules\AgencyApp\Services\AgencyWalletHelper::adjustPaid((int) $ownerId, (float) $amount, 'agency_owner', (int) $ownerId);
    } else {
        Modules\Wallet\Helpers\WalletHelper::adjustPaid((int) $ownerId, (float) $amount, 'user', (int) $ownerId);
    }
    echo "ok\n";
} catch (\Throwable $e) {
    echo get_class($e) . "\n";
}
