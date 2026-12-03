<?php

// Worker for SendMoneyRaceWritesOneLedgerLineTest (#1045 P3-1): one call of ChargeRepoService::sendMoney.
//   php send_money_race_worker.php <senderId> <receiverUid> <count>     prints "ok" or the exception class as its last line.
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $senderId, $receiverUid, $count] = $argv;
$sender = App\Models\User::findOrFail((int) $senderId);
auth()->setUser($sender);

Tests\Support\TwoProcessRace::arrive();

try {
    app(Modules\PaymentGateways\Services\ChargeRepoService::class)->sendMoney($sender, $receiverUid, (int) $count);
    echo "ok\n";
} catch (\Throwable $e) {
    echo get_class($e) . "\n";
}
