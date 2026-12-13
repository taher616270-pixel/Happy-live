<?php

/**
 * One side of the race of two holds on one agency wallet (Modules\AgencyApp\Tests\Feature\Wallet\AgencyWalletReserveRaceTest), through
 * AgencyWalletHelper::reserve (ManagesLedgerWallet::ledgerReserve). A real process, released by the barrier.
 *
 *   php agency_wallet_reserve_race_worker.php first <agencyId> <usd>   - reserves; on its own read of the wallet row inside the transaction it says
 *                                                                       so (a file next to the barrier), waits until the second says it is
 *                                                                       reserving, then 700 ms more before it goes on and commits
 *   php agency_wallet_reserve_race_worker.php second <agencyId> <usd>  - waits until the first has read the row, says it is reserving, then reserves
 *
 * Each prints DONE or EXC <exception class> <message>. With the row locked by the first read, the second waits for the first's commit and
 * then sees the hold; without the lock it reads the row as it was and both holds stand.
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

[, $mode, $agencyId, $usd] = $argv;
$dir = dirname((string) getenv('TWO_PROCESS_RACE_BARRIER'));
$read = $dir . DIRECTORY_SEPARATOR . 'the-first-read-the-row';
$reserving = $dir . DIRECTORY_SEPARATOR . 'the-second-is-reserving';
$wait = function (string $file): void {
    for ($i = 0; ! file_exists($file) && $i < 40000; $i++) {
        usleep(500);
    }
};

if ($mode === 'first') {
    $paused = false;
    DB::listen(function ($query) use (&$paused, $read, $reserving, $wait): void {
        // the read of the wallet row INSIDE the hold's transaction (firstOrCreate reads it before, outside any transaction)
        if ($paused || DB::transactionLevel() < 1 || ! str_starts_with(strtolower(ltrim($query->sql)), 'select') || ! str_contains($query->sql, 'agency_wallets')) {
            return;
        }
        $paused = true;
        touch($read);
        $wait($reserving);
        usleep(700_000);
    });
}

Tests\Support\TwoProcessRace::arrive();
if ($mode === 'second') {
    $wait($read);
    touch($reserving);
}

try {
    Modules\AgencyApp\Services\AgencyWalletHelper::reserve((int) $agencyId, $usd, 'withdrawal', null);
    echo "DONE\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 120) . "\n";
}
