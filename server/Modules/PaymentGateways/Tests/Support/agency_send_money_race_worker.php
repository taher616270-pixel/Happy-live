<?php

/**
 * One side of a race of two sends from ONE charge agency's coins (see Tests\Feature\Regression\ChargeAgentSendRaceTest). A real process, released by TwoProcessRace.
 *
 *   php agency_send_money_race_worker.php <agentUserId> <receiverUserId> <coins> <door: old|new>
 *
 * old = the old door (ChargeRepoService::sendMoney), new = the transfer of the agency (chargeAgencyToAnother, type user).
 * Prints one line: "ok", or the exception class and its message.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $agentId, $receiverId, $coins, $door] = $argv;
$agent = App\Models\User::findOrFail((int) $agentId);
auth()->setUser($agent);

Tests\Support\TwoProcessRace::arrive();

try {
    $service = app(Modules\PaymentGateways\Services\ChargeRepoService::class);
    if ($door === 'old') {
        $service->sendMoney($agent, $receiverId, $coins);
    } else {
        $service->chargeAgencyToAnother($agent, new Illuminate\Http\Request(['type' => 'user', 'id' => $receiverId, 'amount' => $coins]));
    }
    echo "ok\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 120) . "\n";
}
