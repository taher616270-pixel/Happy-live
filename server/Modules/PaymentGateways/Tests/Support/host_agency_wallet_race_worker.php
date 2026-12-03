<?php
// one side of HostAgencyWalletRaceTest (mariam 11-21): php host_agency_wallet_race_worker.php <root> <ownerId> <receiverId> <usd>  -> prints "R <status> <success> <message>"
[, $root, $ownerId, $receiverId, $usd] = $argv;
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$owner = App\Models\User::findOrFail((int) $ownerId);
Illuminate\Support\Facades\Auth::login($owner);
Illuminate\Support\Facades\Cache::put('host_agency', 1);
$request = Illuminate\Http\Request::create('/', 'POST', ['type' => 'user', 'id' => (string) $receiverId, 'amount' => $usd]);
$request->setUserResolver(fn () => $owner);
$controller = app(Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController::class);

Tests\Support\TwoProcessRace::arrive();
try {
    $answer = $controller->ChargeDollarForOwner_to_users($request);
    $d = $answer->getData(true);
    echo 'R ' . $answer->getStatusCode() . ' ' . (int) ($d['success'] ?? 0) . ' ' . substr((string) ($d['message'] ?? ''), 0, 100) . "\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
