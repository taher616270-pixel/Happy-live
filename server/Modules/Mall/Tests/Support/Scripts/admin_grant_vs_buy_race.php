<?php
// A real race: the admin tool "dedicate an item" (WareDedicateAction, or DedicateAction with the Ware row) and a purchase
// of the SAME item by the SAME user, at the same instant, in two PHP processes against COMMITTED rows.
//
//   php admin_grant_vs_buy_race.php drive <iterations> <scenario> <tool>
//        scenario: unstarted (a bought, never used pack) | running (a pack with a running clock)
//        tool: ware (WareDedicateAction) | row (DedicateAction)
//   php admin_grant_vs_buy_race.php worker <admin|buy> <userId> <wareId> <startMicro> <adminId> <tool>
//
// Run by AdminGrantVersusPurchaseRaceTest in its own process (the rows have to be COMMITTED for a second process to see them).

putenv('APP_ENV=testing');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
$root = dirname(__DIR__, 5);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

\App\Facades\RedisService::swap(new class {
    public function __call($m, $a)
    {
        return null;
    }
});
\Illuminate\Support\Facades\Queue::fake();
\Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 200)]);

if (($argv[1] ?? '') === 'worker') {
    [$kind, $uid, $wid, $start, $adminId, $tool] = [$argv[2], (int) $argv[3], (int) $argv[4], (float) $argv[5], (int) $argv[6], $argv[7] ?? 'ware'];
    $user = \App\Models\User::find($uid);
    while (microtime(true) < $start) {
        usleep(200);
    }
    if ($kind === 'buy') {
        $response = app(\Modules\Mall\Services\MallService::class)->buyWares($user, $wid, 1);
        echo json_encode(['status' => $response->getStatusCode()]), "\n";
        exit(0);
    }

    Auth::shouldUse('admin');
    Auth::guard('admin')->loginUsingId($adminId);
    $request = Request::create('/admin/_handle_action_', 'POST', ['id' => $wid, 'days' => 5] + ($tool === 'row' ? ['user_id' => $user->id] : ['user_uid' => (string) \App\Support\Identity\UserNumber::of($user)]));
    app()->instance('request', $request);
    ob_start();
    if ($tool === 'row') {
        $result = (new \Modules\Mall\Admin\Actions\DedicateAction())->handle(\Modules\Mall\Models\Ware::find($wid), $request);
    } else {
        $result = (new \Modules\Mall\Admin\Actions\WareDedicateAction())->handle($request);
    }
    $data = $result->send()->getData(true);
    ob_end_clean();
    echo json_encode(['type' => $data['toastr']['type'] ?? null, 'status' => ($data['status'] ?? false) ? 200 : 500]), "\n";
    exit(0);
}

$iterations = (int) ($argv[2] ?? 1);
$scenario = $argv[3] ?? 'unstarted';
$tool = $argv[4] ?? 'ware';
$startDi = 100000;
$out = [];
// The test class provisions the 'administrator' role through ProvisionsAdminRbac before it starts this driver.

for ($i = 0; $i < $iterations; $i++) {
    $uid = DB::table('users')->insertGetId(['name' => 'QAADMRACE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $startDi, 'created_at' => now(), 'updated_at' => now()]);
    $wid = DB::table('wares')->insertGetId(['name' => 'QA-ADM-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $adminId = DB::table('admin_users')->insertGetId(['email' => 'qaadm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QAADM', 'type' => 'employee', ...(\Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []), 'created_at' => now(), 'updated_at' => now()]);
    $roleId = DB::table('admin_roles')->where('slug', 'administrator')->value('id');
    DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);

    $initialExpire = $scenario === 'running' ? time() + 100 * 86400 : null;
    $pid = DB::table('packs')->insertGetId(['user_id' => $uid, 'type' => 4, 'get_type' => 4, 'target_id' => $wid, 'num' => 1, 'days' => 7, 'expire' => $initialExpire, 'is_used' => $scenario === 'running' ? 1 : 0, 'using' => 0, 'use_num' => 0, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);

    $start = microtime(true) + 1.5;
    $procs = [];
    $pipes = [];
    foreach (['admin', 'buy'] as $n => $kind) {
        $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $kind, $uid, $wid, sprintf('%.6f', $start), $adminId, $tool], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
    }
    // Certain, not hoped for: this process holds the pack row until just after both start. A writer that read the pack
    // WITHOUT a lock has read it by then, waits at its write, and writes numbers built from that stale read over the other's.
    DB::beginTransaction();
    DB::table('packs')->where('id', $pid)->lockForUpdate()->first();
    while (microtime(true) < $start + 0.8) {
        usleep(1000);
    }
    DB::commit();

    $answers = [];
    foreach ($procs as $n => $p) {
        $answers[] = trim(stream_get_contents($pipes[$n][1]));
        stream_get_contents($pipes[$n][2]);
        proc_close($p);
    }

    $packs = DB::table('packs')->where('user_id', $uid)->whereNull('deleted_at')->get();
    $pack = $packs->first();
    $paid = $startDi - (int) DB::table('users')->where('id', $uid)->value('coin_balance');
    $out[] = [
        'packs' => $packs->count(),
        'units_bought' => (int) round($paid / 100),
        'num' => (int) ($pack->num ?? 0),
        // A grant that puts the item on STARTS the pack (its clock becomes `expire`, and `days` stops being the carrier), a
        // purchase over a pack that was started first extends `expire` instead. Which of the two ran first is the race itself, so
        // the days the user holds are read from whichever carries them: both orders must add up to the same total.
        'days' => $pack && $pack->expire ? (int) round(((int) $pack->expire - time()) / 86400) : (int) ($pack->days ?? 0),
        'expire_added_days' => $initialExpire === null ? null : round(((int) ($pack->expire ?? 0) - $initialExpire) / 86400, 2),
        'answers' => $answers,
    ];

    DB::table('packs')->where('user_id', $uid)->delete();
    DB::table('user_coin_logs')->where('user_id', $uid)->delete();
    DB::table('admin_role_users')->where('user_id', $adminId)->delete();
    DB::table('admin_users')->where('id', $adminId)->delete();
    DB::table('wares')->where('id', $wid)->delete();
    DB::table('users')->where('id', $uid)->delete();
}


echo json_encode($out), "\n";
