<?php

// One side of AgencyTopupDecideRaceTest: a real PHP process that approves ONE top-up request through AgencyTopupService::decide.
//   php agency_topup_decide_race_worker.php <requestId> <adminId> [hold|follow]
// Prints DONE | EXC <class> <reason or message>.
//
// The deterministic pair: `hold` stops the moment it has READ the agency's balance (the plain or the locked select on `agencies` inside decide) and waits until
// `follow` has started its own approval, then 700 ms more; `follow` waits until `hold` has read the balance, says it is trying, then approves. With the agency
// row locked the follower waits for the holder's commit and then sees the new balance (balance_full); a balance read WITHOUT the lock lets both pass the ceiling.

error_reporting(0);
ini_set('display_errors', '0');

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $requestId, $adminId] = $argv;
$mode = $argv[3] ?? '';
$dir = dirname((string) getenv('TWO_PROCESS_RACE_BARRIER'));
$holds = $dir . DIRECTORY_SEPARATOR . 'the-holder-read-the-balance';
$trying = $dir . DIRECTORY_SEPARATOR . 'the-follower-is-trying';
$wait = function (string $file): void {
    for ($i = 0; ! file_exists($file) && $i < 20000; $i++) {
        usleep(500);
    }
};

if ($mode === 'hold') {
    $paused = false;
    Illuminate\Support\Facades\DB::listen(function ($query) use (&$paused, $holds, $trying, $wait) {
        $sql = strtolower($query->sql);
        if (! $paused && str_starts_with($sql, 'select') && str_contains($sql, 'from `agencies`') && str_contains($sql, '`coins`') && str_contains($sql, '`is_frozen`')) {
            $paused = true;
            touch($holds);
            $wait($trying);
            usleep(700_000);
        }
    });
}

Tests\Support\TwoProcessRace::arrive();

if ($mode === 'follow') {
    $wait($holds);
    touch($trying);
}

try {
    (new Modules\PaymentGateways\Services\AgencyTopupService())->decide((int) $requestId, true, (int) $adminId);
    echo "DONE\n";
} catch (Modules\PaymentGateways\Exceptions\AgencyRequestRefused $e) {
    echo 'EXC AgencyRequestRefused ' . $e->reason . "\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
