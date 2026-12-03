<?php
// two senders (A, B) each hold one UNOPENED pack of the SAME ware and send it to the SAME receiver R at the same instant.
// Correct: one lands (200), the other is refused (405), R holds ONE row. The driver holds R's users row until both workers are booted.
//   php send_pack_race.php drive <iterations>     |  php send_pack_race.php worker <senderId> <packId> <receiverId> <goFile>
putenv('APP_ENV=testing');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
$root = dirname(__DIR__, 5);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

\App\Facades\RedisService::swap(new class { public function __call($m, $a) { return null; } });
\Illuminate\Support\Facades\Queue::fake();
\Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 200)]);

if (($argv[1] ?? '') === 'worker') {
    [$sid, $pid, $ruid, $goFile] = [(int) $argv[2], (int) $argv[3], (string) $argv[4], (string) $argv[5]];
    $user = \App\Models\User::find($sid);
    $req = \Illuminate\Http\Request::create('/api/send_pack', 'POST', ['pack_id' => $pid, 'to_user_id' => $ruid]);
    echo "READY\n"; flush();
    while (! is_file($goFile)) usleep(200);
    try {
        $resp = app(\Modules\Mall\Services\PackSender::class)->send($user, $req);
        echo json_encode(['status' => $resp->getStatusCode()]), "\n";
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'EXC ' . substr($e->getMessage(), 0, 80)]), "\n";
    }
    exit(0);
}

$out = [];
for ($i = 0; $i < (int) ($argv[2] ?? 1); $i++) {
    $mk = fn ($n) => DB::table('users')->insertGetId(['name' => 'QASENDRACE' . $n, 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    [$a, $b, $r] = [$mk('a'), $mk('b'), $mk('r')];
    $ruid = (string) $r;
    $wid = DB::table('wares')->insertGetId(['name' => 'QA-SPR-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $pk = fn ($u) => DB::table('packs')->insertGetId(['user_id' => $u, 'type' => 4, 'get_type' => 4, 'target_id' => $wid, 'num' => 1, 'is_read' => 1, 'is_used' => 0, 'using' => 0, 'use_num' => 1, 'price' => 100, 'days' => 7, 'expire' => null, 'created_at' => now(), 'updated_at' => now()]);
    $pa = $pk($a); $pb = $pk($b);
    $goFile = storage_path('framework/cache/send-race-go-' . uniqid('', true));
    $procs = []; $pipes = [];
    foreach ([[$a, $pa], [$b, $pb]] as $n => [$sid, $pid]) {
        $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'worker', $sid, $pid, $ruid, $goFile], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n]);
    }
    foreach ([0, 1] as $n) { while (($line = fgets($pipes[$n][1])) !== false && trim($line) !== 'READY') {} }
    DB::beginTransaction();
    DB::table('users')->where('id', $r)->lockForUpdate()->value('id');
    touch($goFile);
    $until = microtime(true) + 1.0;
    while (microtime(true) < $until) usleep(1000);
    DB::commit();
    $st = [];
    foreach ($procs as $n => $p) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", stream_get_contents($pipes[$n][1])))));
        $st[] = (string) end($lines);
        proc_close($p);
    }
    @unlink($goFile);
    $out[] = ['workers' => $st, 'receiver_rows' => DB::table('packs')->where('user_id', $r)->where('target_id', $wid)->count()];
    DB::table('packs')->where('target_id', $wid)->delete();
    DB::table('wares')->where('id', $wid)->delete();
    DB::table('users')->whereIn('id', [$a, $b, $r])->delete();
}
echo json_encode($out), "\n";
