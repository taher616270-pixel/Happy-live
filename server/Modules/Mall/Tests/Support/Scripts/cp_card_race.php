<?php
// Two real PHP processes buy the CP seats card for the same user at the same instant.
//
//   php cp_card_race.php drive <iterations> <scenario>   - creates committed rows, runs two workers, prints one JSON
//                                                          array (one entry per iteration), removes its rows.
//                                                          scenario: first (no card yet) | running (a card exists)
//   php cp_card_race.php worker <userId> <wareId> <goFile>   - one buyer (started by drive)
//
// Run by CpSeatsCardRaceTest in its own process: the rows have to be COMMITTED for a second process to see them.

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
    [$uid, $wid, $goFile] = [(int) $argv[2], (int) $argv[3], (string) $argv[4]];
    $user = \App\Models\User::find($uid);
    $seatCards = app(\Modules\Mall\Contracts\SeatCards::class);
    // booted: say so, then wait for the go-file (the driver writes it once it holds the card's row), however long the boot took on a busy machine
    echo "READY\n";
    flush();
    while (! is_file($goFile)) {
        usleep(200);
    }
    if (($argv[5] ?? 'buy') === 'reward') {
        // a prize handed over at the same instant (the reward path takes no lock on the user's row)
        $granted = app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, \Modules\Mall\Models\Ware::find($wid), 30, null, 'race', 0);
        echo json_encode(['status' => $granted ? 200 : 500]), "\n";
        exit(0);
    }
    $sold = $seatCards->sell($user, $wid)['result'] === \Modules\Mall\Contracts\SeatCards::SOLD;
    echo json_encode(['status' => $sold ? 200 : 409]), "\n";
    exit(0);
}

$iterations = (int) ($argv[2] ?? 1);
$scenario = $argv[3] ?? 'first';
$startDi = 100000;
$out = [];

for ($i = 0; $i < $iterations; $i++) {
    $uid = DB::table('users')->insertGetId(['name' => 'QACPRACE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $startDi, 'created_at' => now(), 'updated_at' => now()]);
    $wid = DB::table('wares')->insertGetId(['name' => 'QA-CPR-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $initialExpire = time() + 100 * 86400;
    unset($pid);
    $rewardRace = $scenario === 'reward_running';
    if ($scenario === 'running' || $rewardRace) {
        $pid = DB::table('packs')->insertGetId(['user_id' => $uid, 'type' => 100, 'get_type' => 4, 'target_id' => $wid, 'num' => 1, 'days' => 30, 'expire' => $initialExpire, 'is_used' => 1, 'using' => 1, 'use_num' => 3, 'created_at' => now(), 'updated_at' => now()]);
    }

    $goFile = storage_path('framework/cache/card-race-' . uniqid('', true));
    $procs = [];
    $pipes = [];
    foreach ([0, 1] as $n) {
        $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $uid, $wid, $goFile, $rewardRace && $n === 1 ? 'reward' : 'buy'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
    }
    // The race is made certain, not hoped for: while a card exists, this process holds its row until just after the
    // buyers start. A buyer that reads the card WITHOUT a lock reads it now, waits at its write, and then writes its
    // stale numbers over whatever the other one left; a buyer that reads it under lock waits at the READ, and sees the
    // other's result.
    // both buyers are booted and waiting before the row is taken and the go is given: the window cannot be missed by a slow boot
    foreach ([0, 1] as $n) {
        while (($line = fgets($pipes[$n][1])) !== false && trim($line) !== 'READY') {
        }
    }
    if (isset($pid)) {
        DB::beginTransaction();
        DB::table('packs')->where('id', $pid)->lockForUpdate()->first();
        touch($goFile);
        $until = microtime(true) + 0.8;
        while (microtime(true) < $until) {
            usleep(1000);
        }
        DB::commit();
    } else {
        touch($goFile);
    }

    $statuses = [];
    foreach ($procs as $n => $p) {
        // A worker's answer is the LAST line it printed: a PHP notice or deprecation that reaches stdout before it (display_errors is on
        // in a CLI run) is not part of the answer, and reading the whole output made the test fail on a run whose data was right.
        $lines = array_values(array_filter(array_map('trim', explode("\n", stream_get_contents($pipes[$n][1])))));
        $statuses[] = (string) end($lines);
        proc_close($p);
    }

    @unlink($goFile);
    $packs = DB::table('packs')->where('user_id', $uid)->get();
    $paid = $startDi - (int) DB::table('users')->where('id', $uid)->value('coin_balance');
    $out[] = [
        'paid' => $paid,
        'units_paid_for' => (int) round($paid / 100),
        'packs' => $packs->count(),
        'use_num' => (int) ($packs->first()->use_num ?? 0),
        'days_left' => $packs->count() ? round(((int) $packs->first()->expire - ($scenario === 'first' ? time() : $initialExpire)) / 86400, 2) : null,
        'log_rows' => DB::table('user_coin_logs')->where('user_id', $uid)->count(),
        'workers' => $statuses,
    ];

    DB::table('packs')->where('user_id', $uid)->delete();
    DB::table('user_coin_logs')->where('user_id', $uid)->delete();
    DB::table('wares')->where('id', $wid)->delete();
    DB::table('users')->where('id', $uid)->delete();
}

echo json_encode($out), "\n";
