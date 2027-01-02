<?php
// php gift_worker.php <db> <userId> <agencyId> <diamonds> <releaseMicro> <mode live|late> <lateMicro>
require __DIR__ . '/boot.php';
[, , $userId, $agencyId, $diamonds, $release, $mode, $late] = $argv;
use Modules\Targets\Services\Earnings\UnitTargetLedger as L;
use Modules\Targets\Services\Earnings\UnitTargetSystem as S;
qa_wait_until((int) $release);
\Illuminate\Support\Facades\Cache::flush();
$sentAt = time(); $sentMs = qa_now_ms();
try {
    if ($mode === 'late') {
        $saw = S::isUnit(); $epoch = $saw ? L::currentEpoch() : 0;
        qa_wait_until((int) $late);
        incrementMonthlyDiamond((int) $userId, (int) $diamonds, $sentAt, (int) $agencyId);
    } else {
        incrementMonthlyDiamond((int) $userId, (int) $diamonds, $sentAt, (int) $agencyId);
        usleep(random_int(0, 4000));
        \Illuminate\Support\Facades\Cache::flush();
        $saw = S::isUnit(); $epoch = $saw ? L::currentEpoch() : 0;
    }
    if ($saw) {
        $key = 'qa-gift-' . getmypid() . '-' . bin2hex(random_bytes(6));
        for ($d = 0; $d < 2; $d++) {
            app(L::class)->accrue((int) $userId, (int) $agencyId, (int) $diamonds, $epoch, L::SOURCE_GIFT, null, $key, $sentAt);
        }
    }
} catch (Throwable $e) { fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n"); exit(1); }
echo 'OK ' . json_encode(['user_id' => (int) $userId, 'diamonds' => (int) $diamonds, 'mode' => $mode, 'sent_ms' => $sentMs, 'saw_unit' => $saw, 'done_ms' => qa_now_ms()]) . "\n";
