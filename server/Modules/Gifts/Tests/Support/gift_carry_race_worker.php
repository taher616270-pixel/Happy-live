<?php

// Worker for GiftCarryRaceTest: one PHP PROCESS that waits at the barrier, then does what RemainingDiamondUsersCommand::processDiamonds does
// around the carry: a transaction, the receiver's users row FOR UPDATE, then GiftLedger::recordCarry(). Last line printed: the carry id | EXC <class>.
//   php gift_carry_race_worker.php <userId> <key>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $key] = $argv;

$ledger = new Modules\Gifts\Services\EloquentGiftLedger();

Tests\Support\TwoProcessRace::arrive();

try {
    $id = Illuminate\Support\Facades\DB::transaction(function () use ($ledger, $userId, $key) {
        App\Models\User::whereKey((int) $userId)->lockForUpdate()->first();

        return $ledger->recordCarry((int) $userId, 70, null, null, $key);
    });
    echo $id . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
