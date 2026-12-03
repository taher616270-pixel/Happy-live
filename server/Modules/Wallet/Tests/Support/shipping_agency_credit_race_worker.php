<?php

// Worker for ShippingAgencyCoinClaimTest: one PHP PROCESS that waits at the gate, then claims one coin_logs row.
//   php shipping_agency_credit_race_worker.php <coinLogId>
// prints CREDITED when this process credited the agency, FALSE when the claim answered false (already claimed / nothing to credit),
// THROWN:<class> when it threw (the class is the diagnostic; a deadlock or a lock timeout would show here).

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $coinLogId] = $argv;
$log = Modules\Wallet\Entities\CoinLog::query()->findOrFail((int) $coinLogId);

Tests\Support\TwoProcessRace::arrive();

try {
    $r = Modules\Wallet\Helpers\CoinHelper::applyCoinLog($log);
    echo ($r === false ? 'FALSE' : 'CREDITED') . "\n";
} catch (Throwable $e) {
    echo 'THROWN:' . get_class($e) . "\n";
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
}
