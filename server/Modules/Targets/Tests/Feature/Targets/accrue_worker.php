<?php
// php accrue_worker.php <db> <userId> <agencyId> <diamonds> <epoch> <sentAt> <key>
require __DIR__ . '/boot.php';
[, , $userId, $agencyId, $diamonds, $epoch, $sentAt, $key] = $argv;
\Illuminate\Support\Facades\Cache::flush();
$t0 = qa_now_ms();
app(\Modules\Targets\Services\Earnings\UnitTargetLedger::class)->accrue((int) $userId, (int) $agencyId, (int) $diamonds, (int) $epoch, 'gift', null, $key, (int) $sentAt);
echo 'OK ' . json_encode(['start_ms' => $t0, 'done_ms' => qa_now_ms()]) . "\n";
