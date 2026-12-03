<?php

/**
 * One side of a country -> agency sale race (see Tests\Feature\Regression\ShippingLayerChargeRaceTest). A real process, released by TwoProcessRace.
 *
 *   php shipping_charge_race_worker.php <countryAccountId> <agencyId> <coins> <operationKey>
 *
 * Prints one line: "sold", "already", or "refused:<reason>" (the engine's own refusal) or the exception class.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $countryAccountId, $agencyId, $coins, $key] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    $seller = Illuminate\Support\Facades\DB::table('admin_users')->where('id', (int) $countryAccountId)->first();
    $agency = Modules\PaymentGateways\Entities\ShippingAgency::findOrFail((int) $agencyId);
    $applied = app(Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)->sellToAgency($seller, $agency, (int) $coins, $key);
    echo $applied ? "sold\n" : "already\n";
} catch (RuntimeException $e) {
    echo 'refused:' . substr($e->getMessage(), 0, 80) . "\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 160) . "\n";
}
