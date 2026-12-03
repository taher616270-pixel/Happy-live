<?php
// Two real PHP processes hand the same product to the same user as a reward at the same instant.
//
//   php reward_grant_race.php drive <iterations> <scenario> [workers]  - creates committed rows, runs the workers, prints one JSON
//                                                               array (one entry per iteration), removes its rows.
//                                                               scenario: first (no pack yet) | held (an unstarted pack exists) |
//                                                               gap (N different users with no pack, neighbours that have one)
//   php reward_grant_race.php worker <userId> <wareId> <startMicro>
//
// Run by RewardGrantRaceTest in its own process: the rows have to be COMMITTED for a second process to see them.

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
    $ware = \Modules\Mall\Models\Ware::find($wid);
    while (microtime(true) < $start) {
        usleep(200);
    }
    $granted = app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 30, null, 'race', 0);
    echo json_encode(['granted' => (bool) $granted]), "\n";
    exit(0);
}

$iterations = (int) ($argv[2] ?? 1);
$scenario = $argv[3] ?? 'first';
$out = [];

if ($scenario === 'gap') {
    // N DIFFERENT users with no pack each get the same product at the same instant, with neighbours (by user id) that
    // DO hold packs: the users with none sit in one gap of the packs indexes. Locking the search (user_id, target_id)
    // takes that gap and the inserts deadlock (1213); every grant must still land.
    $workers = (int) ($argv[4] ?? 4);
    for ($i = 0; $i < $iterations; $i++) {
        $mk = fn () => DB::table('users')->insertGetId(['name' => 'QARGRGAP', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $mkWare = fn () => DB::table('wares')->insertGetId(['name' => 'QA-RGRG-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $wid = $mkWare();
        $other = $mkWare();
        $before = $mk();
        $uids = [];
        for ($n = 0; $n < $workers; $n++) {
            $uids[] = $mk();
        }
        $after = $mk();
        foreach ([$before, $after] as $neighbour) {
            DB::table('packs')->insert(['user_id' => $neighbour, 'type' => 5, 'get_type' => 4, 'target_id' => $other, 'num' => 1, 'days' => 30, 'created_at' => now(), 'updated_at' => now()]);
        }

        $start = microtime(true) + 1.5;
        $procs = [];
        $pipes = [];
        foreach ($uids as $n => $uid) {
            $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $uid, $wid, sprintf('%.6f', $start)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
        }
        $statuses = [];
        foreach ($procs as $n => $p) {
            $statuses[] = trim(stream_get_contents($pipes[$n][1]));
            stream_get_contents($pipes[$n][2]);
            proc_close($p);
        }
        $landed = DB::table('packs')->whereIn('user_id', $uids)->where('target_id', $wid)->whereNull('deleted_at')->count();
        $out[] = ['workers' => $workers, 'landed' => $landed, 'answers' => $statuses];

        $all = array_merge([$before], $uids, [$after]);
        DB::table('packs')->whereIn('user_id', $all)->delete();
        DB::table('wares')->whereIn('id', [$wid, $other])->delete();
        DB::table('users')->whereIn('id', $all)->delete();
    }
    echo json_encode($out), "\n";
    exit(0);
}

for ($i = 0; $i < $iterations; $i++) {
    $uid = DB::table('users')->insertGetId(['name' => 'QARGR', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $wid = DB::table('wares')->insertGetId(['name' => 'QA-RGR-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    unset($pid);
    if ($scenario === 'held') {
        $pid = DB::table('packs')->insertGetId(['user_id' => $uid, 'type' => 5, 'get_type' => 4, 'target_id' => $wid, 'num' => 1, 'days' => 30, 'expire' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    $start = microtime(true) + 1.5;
    $procs = [];
    $pipes = [];
    foreach ([0, 1] as $n) {
        $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $uid, $wid, sprintf('%.6f', $start)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
    }
    // The race is made certain, not hoped for: this process holds the user's row (and the pack) until just after the
    // workers start. A grant that reads the pack WITHOUT a lock reads it now, waits at its write, and then writes its
    // stale numbers over the other one's; one that locks first waits at the READ and sees the other's result.
    DB::beginTransaction();
    DB::table('users')->where('id', $uid)->lockForUpdate()->first();
    if (isset($pid)) {
        DB::table('packs')->where('id', $pid)->lockForUpdate()->first();
    }
    while (microtime(true) < $start + 0.8) {
        usleep(1000);
    }
    DB::commit();

    $statuses = [];
    foreach ($procs as $n => $p) {
        $statuses[] = trim(stream_get_contents($pipes[$n][1]));
        proc_close($p);
    }

    $packs = DB::table('packs')->where('user_id', $uid)->whereNull('deleted_at')->get();
    $out[] = [
        'packs' => $packs->count(),
        'days' => (int) ($packs->first()->days ?? 0),
        'num' => (int) ($packs->first()->num ?? 0),
        'workers' => $statuses,
    ];

    DB::table('packs')->where('user_id', $uid)->delete();
    DB::table('wares')->where('id', $wid)->delete();
    DB::table('users')->where('id', $uid)->delete();
}

echo json_encode($out), "\n";
