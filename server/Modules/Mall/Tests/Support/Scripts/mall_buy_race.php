<?php
// Two real PHP processes buy the same ware for the same user at the same instant (#423).
//
//   php mall_buy_race.php drive <iterations> <scenario>   - creates committed rows, runs two workers, prints one JSON line per
//                                                           iteration, removes its rows. scenario: unstarted | running
//   php mall_buy_race.php worker <userId> <wareId> <startMicro>   - one buyer (started by drive)
//
// Run by PurchaseRaceTest in its own process: the rows have to be COMMITTED for a second process to see them, which a test
// inside a transaction cannot do. The two buyers go through MallService::buyWares() exactly as the API does (two different
// idempotency keys are two different requests, so neither is a replay of the other).

putenv('APP_ENV=testing');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
$root = dirname(__DIR__, 5);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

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
    [$uid, $wid, $start] = [(int) $argv[2], (int) $argv[3], (float) $argv[4]];
    $user = \App\Models\User::find($uid);
    $service = app(\Modules\Mall\Services\MallService::class);
    while (microtime(true) < $start) {
        usleep(200);
    }
    $receiver = (int) ($argv[5] ?? 0);
    $response = $receiver ? $service->sendWare($user, $wid, $receiver, 1) : $service->buyWares($user, $wid, 1);
    echo json_encode(['status' => $response->getStatusCode()]), "\n";
    exit(0);
}

$iterations = (int) ($argv[2] ?? 1);
$scenario = $argv[3] ?? 'unstarted';
// gift_unstarted | gift_running: two DIFFERENT senders gift the same receiver's pack (the receiver's row is not the one service() locks)
$gift = str_starts_with($scenario, 'gift_');
$scenario = $gift ? substr($scenario, 5) : $scenario;
$startDi = 100000;
$out = [];

for ($i = 0; $i < $iterations; $i++) {
    $uid = DB::table('users')->insertGetId(['name' => 'QA423RACE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $startDi, 'created_at' => now(), 'updated_at' => now()]);
    $wid = DB::table('wares')->insertGetId(['name' => 'QA-423R-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $initialExpire = $scenario === 'running' ? time() + 100 * 86400 : null;
    $pid = DB::table('packs')->insertGetId(['user_id' => $uid, 'type' => 4, 'get_type' => 4, 'target_id' => $wid, 'num' => 1, 'days' => 7, 'expire' => $initialExpire, 'is_used' => $scenario === 'running' ? 1 : 0, 'using' => 0, 'use_num' => 0, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);

    $senders = [];
    if ($gift) {
        foreach ([0, 1] as $n) {
            $senders[$n] = DB::table('users')->insertGetId(['name' => 'QA423RACE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $startDi, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    $start = microtime(true) + 1.5;
    $procs = [];
    $pipes = [];
    foreach ([0, 1] as $n) {
        $procs[$n] = proc_open(array_merge([PHP_BINARY, __FILE__, 'worker', $gift ? $senders[$n] : $uid, $wid, sprintf('%.6f', $start)], $gift ? [$uid] : []), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
    }
    $statuses = [];
    foreach ($procs as $n => $p) {
        $statuses[] = trim(stream_get_contents($pipes[$n][1]));
        proc_close($p);
    }

    $pack = DB::table('packs')->where('id', $pid)->first();
    $payers = $gift ? $senders : [$uid];
    $paid = $startDi * count($payers) - (int) DB::table('users')->whereIn('id', $payers)->sum('coin_balance');
    $units = (int) round($paid / 100);
    $out[] = [
        'paid' => $paid,
        'units_paid_for' => $units,
        'num' => (int) $pack->num,
        'days' => (int) $pack->days,
        'expire_added_days' => $initialExpire === null ? null : round(((int) $pack->expire - $initialExpire) / 86400, 2),
        'workers' => $statuses,
    ];

    DB::table('packs')->where('user_id', $uid)->delete();
    DB::table('user_coin_logs')->whereIn('user_id', array_merge([$uid], $senders))->delete();
    DB::table('wares')->where('id', $wid)->delete();
    DB::table('users')->whereIn('id', array_merge([$uid], $senders))->delete();
}

echo json_encode($out), "\n";
