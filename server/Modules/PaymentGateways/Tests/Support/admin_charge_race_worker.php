<?php

// Worker for AdminChargeRaceWritesOneLedgerLineTest: one PHP PROCESS that waits at the barrier, then presses the admin charge once.
// Last line printed: ok | refused | NOGATE | EXC <class>: <message>
//   php admin_charge_race_worker.php <adminId> <userId> <increment|decrement> <amount> [charge_key]

error_reporting(0);
ini_set('display_errors', '0');

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $adminId, $userId, $type, $amount] = $argv;
$key = $argv[5] ?? null;

$admin = App\Models\Admin::findOrFail((int) $adminId);
app('auth')->shouldUse('admin');
auth('admin')->setUser($admin);
Encore\Admin\Facades\Admin::guard()->setUser($admin);

Tests\Support\TwoProcessRace::arrive(280);
if (! file_exists((string) getenv('TWO_PROCESS_RACE_BARRIER'))) {
    echo "NOGATE\n";
    exit(0);
}

try {
    $action = new Modules\PaymentGateways\Admin\Actions\UsersChargeAction();
    $action->setUserId((int) $userId);
    $response = $action->handle(new Illuminate\Http\Request([
        'userId' => (int) $userId, 'charge_type' => $type, 'amount' => $amount, 'admin_note' => 'race race race', 'charge_key' => $key,
    ]));
    $toast = $response->send()->getData(true)['toastr']['type'] ?? '';
    echo ($toast === 'success' ? 'ok' : 'refused') . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 80) . "\n";
}
