<?php

// Worker for BagSendRefusesOversellUnderRaceTest (backend issue #936): one PHP PROCESS that does one bag
// send the way GiftLogService::sendGift does it - the friendly pre-check first, then (released together with the other
// process by the barrier) the charge that actually takes the units out of the bag.
// Last line printed: ok:<units> | refused:<stage>:<message> | EXC <class>: <message>.
//   php bag_send_race_worker.php <senderId> <giftId> <units> <totalPrice>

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
    $payment->assertAffordable($user, $gift, 'bag', (int) $units, (int) $total);
    $payment->assertVipAllowed($user, $gift, 'bag', (int) $units);
} catch (\Throwable $e) {
    echo 'refused:precheck:' . substr($e->getMessage(), 0, 60) . "\n";
    exit(0);
}

Tests\Support\TwoProcessRace::arrive();

try {
    $payment->charge($user, $gift, 'bag', (int) $units, (int) $total);
    echo 'ok:' . (int) $units . "\n";
} catch (Modules\Gifts\Exceptions\GiftNotSendableException $e) {
    echo 'refused:charge:' . substr($e->getMessage(), 0, 60) . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 80) . "\n";
}
