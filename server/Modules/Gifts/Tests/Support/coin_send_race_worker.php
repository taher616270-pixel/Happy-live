<?php

// Worker for GiftCoinDebitThroughTheLedgerTest: one PHP PROCESS that pays one coin gift the way a send does it - the friendly pre-check first,
// then (released together with the other process by the barrier) the charge that really takes the coins.
// Last line printed: ok | refused:<message> | EXC <class>: <message>.
//   php coin_send_race_worker.php <senderId> <giftId> <units> <totalPrice>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $giftId, $units, $total] = $argv;

$user = App\Models\User::findOrFail((int) $userId);
$gift = Modules\Gifts\Entities\Gift::findOrFail((int) $giftId);
$payment = $app->make(Modules\Gifts\Services\GiftPayment::class);

try {
    $payment->assertAffordable($user, $gift, 'coins', (int) $units, (int) $total);
} catch (\Throwable $e) {
    echo 'refused:precheck:' . substr($e->getMessage(), 0, 60) . "\n";
    exit(0);
}

Tests\Support\TwoProcessRace::arrive();

try {
    Illuminate\Support\Facades\DB::transaction(fn () => $payment->charge($user, $gift, 'coins', (int) $units, (int) $total));
    echo "ok\n";
} catch (Modules\Wallet\Exceptions\NotInfMoneyException $e) {
    echo 'refused:' . substr($e->getMessage(), 0, 60) . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 80) . "\n";
}
