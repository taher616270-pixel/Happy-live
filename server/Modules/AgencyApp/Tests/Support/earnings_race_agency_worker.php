<?php

// Worker for EarningsActionAgencyRaceTest (#603): one PHP PROCESS that waits at the gate, then runs one
// EarningsAction for one AGENCY. Prints the toast type (success / error) as its last line.
//   php earnings_race_agency_worker.php <agencyId> <direction> <amount> <barrierFile> <adminId>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $agencyId, $direction, $amount, $barrier, $adminId] = $argv;

$actor = App\Models\Admin::findOrFail((int) $adminId);
$app['auth']->shouldUse('admin');
\Encore\Admin\Facades\Admin::guard()->setUser($actor);

Tests\Support\TwoProcessRace::arrive();

$request = Illuminate\Http\Request::create('/x', 'POST', ['id' => $agencyId, 'type' => 'agency', 'amount' => $amount, 'select_type' => $direction]);
$app->instance('request', $request);

try {
    $data = (new Modules\AgencyApp\Actions\EarningsAction())->handle($request)->send()->getData(true);
    echo ($data['toastr']['type'] ?? 'none') . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
