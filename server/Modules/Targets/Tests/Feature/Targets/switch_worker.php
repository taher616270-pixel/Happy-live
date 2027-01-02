<?php
// php switch_worker.php <db> <system unit|tiered>
require __DIR__ . '/boot.php';
[, , $system] = $argv;
\Illuminate\Support\Facades\Cache::flush();
$t0 = qa_now_ms();
try {
    $did = \Modules\Targets\Services\Earnings\UnitTargetSystem::switchTo($system, null);
} catch (\Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}
echo 'OK ' . json_encode(['switched' => $did, 'start_ms' => $t0, 'done_ms' => qa_now_ms()]) . "\n";
