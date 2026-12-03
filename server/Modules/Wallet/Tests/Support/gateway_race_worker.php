<?php

/**
 * One side of a gateway delivery race (see Tests\Feature\PaymentGateways\GatewayDeliveryRaceTest). A real process, released by TwoProcessRace.
 *
 *   php gateway_race_worker.php webhook <coinLogId> <method>              - a callback that settles a pending order (PaymentTrait::webhookPayment)
 *   php gateway_race_worker.php make <reference> <coinId> <userId> <type> - a purchase confirmed by its own reference (PaymentTrait::makePayment)
 *
 * Prints one line: "credited", "already" (the order was settled by the other side), "failed:<reason>" or the exception class.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$delivery = new class {
    use Modules\PaymentGateways\Traits\PaymentTrait;
};

[$self, $action] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    if ($action === 'webhook') {
        [, , $coinLogId, $method] = $argv;
        $answer = $delivery->webhookPayment((int) $coinLogId, $method)->getData(true);
        echo ($answer['status'] ?? null) === true ? "credited\n" : (str_contains((string) ($answer['reason'] ?? ''), 'already') ? "already\n" : 'failed:' . ($answer['reason'] ?? '?') . "\n");
    } elseif ($action === 'stripe_return') {
        // the browser return of Stripe (payment confirmed at Stripe is not asked here): the delivery the controller runs
        [, , $coinLogId] = $argv;
        $answer = (new Modules\PaymentStripe\Http\Controllers\Web\PaymentController())->settleReturn(Modules\Wallet\Entities\CoinLog::findOrFail((int) $coinLogId))->getData(true);
        echo ($answer['success'] ?? null) === true ? "credited
" : 'failed:' . json_encode($answer) . "
";
    } else {
        [, , $reference, $coinId, $userId, $type] = $argv;
        $log = $delivery->makePayment($reference, (int) $coinId, (int) $userId, type: $type);
        echo $log === false ? "already\n" : "credited\n";
    }
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 160) . "\n";
}
