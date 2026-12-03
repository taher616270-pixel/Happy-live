<?php

// Worker for ForfeitCallRaceTest: one PHP PROCESS that opens a transaction, reads (the snapshot a deletion has), waits at the gate, then records a give-up.
//   php forfeit_call_race_worker.php <userId> <thing> <amount> <holdMs>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $thing, $amount, $hold] = $argv;

use Illuminate\Support\Facades\DB;

try {
    DB::beginTransaction();
    DB::table('users')->where('id', (int) $userId)->exists();
    DB::table('f_wallet__coin_ledger')->where('user_id', (int) $userId)->count();
    Tests\Support\TwoProcessRace::arrive();
    $r = Modules\Wallet\Services\Ledger\ForfeitCall::run((int) $userId, 'coins', (int) $amount, 'account_deleted_' . $thing, Modules\Wallet\Services\Ledger\ForfeitCall::key((int) $userId, 'wallet', $thing), null, 'wallet');
    usleep((int) $hold * 1000);
    DB::commit();
    echo "OK {$r}\n";
} catch (Throwable $e) {
    DB::rollBack();
    echo 'ERR ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
