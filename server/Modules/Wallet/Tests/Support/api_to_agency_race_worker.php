<?php

// Worker for AgencyChargeApiPathRaceTest (#637/#642): one call of the real service path behind
// POST charge_dollar_for_owner_to_agency.   php api_to_agency_race_worker.php <senderId> <receiverAgencyId> <amount>
// Prints "ok" or "<ExceptionClass>" as its last line.

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $senderId, $receiverId, $amount] = $argv;
$sender = App\Models\User::findOrFail((int) $senderId);
auth()->setUser($sender);

Tests\Support\TwoProcessRace::arrive();

try {
    app(Modules\PaymentGateways\Services\ChargeRepoService::class)->chargeDollarForOwner_to_agency($sender, (int) $receiverId, $amount);
    echo "ok\n";
} catch (\Throwable $e) {
    echo get_class($e) . "\n";
}
