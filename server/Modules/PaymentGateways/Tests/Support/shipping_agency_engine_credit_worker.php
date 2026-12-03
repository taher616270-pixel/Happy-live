<?php

// Worker for ShippingAgencyEngineCreditTest: one PHP PROCESS that waits at the gate, then credits a shipping agency straight through the engine.
//   php shipping_agency_engine_credit_worker.php <agencyId> <coins>
// prints OK when the credit landed, REFUSED when the engine refused it (overflow on the locked balance).

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $agencyId, $coins] = $argv;
$engine = app(Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class);

Tests\Support\TwoProcessRace::arrive();

try {
    Illuminate\Support\Facades\DB::transaction(fn () => $engine->creditShippingAgencyCoinsInTransaction((int) $agencyId, (int) $coins));
    echo "OK\n";
} catch (RuntimeException $e) {
    echo "REFUSED\n";
} catch (Throwable $e) {
    echo 'THROWN:' . get_class($e) . "\n";
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
}
