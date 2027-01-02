<?php
// php settle_worker.php <db> <releaseMicro> <baselineChangeId>
require __DIR__ . '/boot.php';
[, , $release, $baseline] = $argv;
qa_wait_until((int) $release);
\Illuminate\Support\Facades\Cache::flush();
$deadline = microtime(true) + 20;
do { $id = (int) \Illuminate\Support\Facades\DB::table('unit_target_system_changes')->max('id'); if ($id > (int) $baseline) break; usleep(5000); } while (microtime(true) < $deadline);
if ($id <= (int) $baseline) { fwrite(STDERR, "no change row\n"); exit(1); }
\Illuminate\Support\Facades\Cache::flush();
if (getenv('QA_FAKE_RECONCILE')) {
    \Illuminate\Support\Facades\Bus::fake([\Modules\Targets\Jobs\ReconcileTargetSystemSwitchCarry::class, \Modules\Targets\Jobs\SettleTargetSystemSwitch::class]);
}
$t0 = qa_now_ms();
(new \Modules\Targets\Jobs\SettleTargetSystemSwitch($id))->handle(app(\Modules\Targets\Services\Earnings\UnitTargetLedger::class));
echo 'OK ' . json_encode(['change' => $id, 'start_ms' => $t0, 'done_ms' => qa_now_ms()]) . "\n";
