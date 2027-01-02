<?php
/**
 * One concurrent accrual against a host's unit counter.
 *
 * Usage: php worker.php <database> <userId> <agencyId> <diamonds> <epoch>
 *
 * A real OS process, not a thread and not a second Eloquent connection in the
 * same script: the claim this proves is that two accruals arriving at the same
 * instant cannot both pay the same unit, and only separate connections
 * contending for the same InnoDB row lock can prove it. pcntl_fork does not
 * exist on Windows, so proc_open is the mechanism - the same one
 * tests/Concurrency/AppSettingConcurrency uses.
 */

// config(['cache.default' => 'array']) below used to run AFTER
// bootstrap(), which is too late. This child process does not inherit
// APP_ENV=testing (phpunit only sets it in $_SERVER for its own process), so
// it boots against the plain `.env` - CACHE_DRIVER=file on this machine and
// on every dev box measured. During boot, nwidart/laravel-modules writes each
// enabled module's manifest to that file cache. Twenty processes writing the
// same file at the same instant on Windows means some of them get
// "Permission denied" WHILE BOOTING, before a single line of this script's
// own code runs. $_SERVER/$_ENV are read before .env, so setting the driver
// here - before bootstrap/app.php is even required - is what actually keeps
// boot off the shared file cache; the config() call after bootstrap() only
// ever affected code that ran after the crash.
$_SERVER['CACHE_DRIVER'] = $_ENV['CACHE_DRIVER'] = 'array';
$_SERVER['CACHE_STORE'] = $_ENV['CACHE_STORE'] = 'array';
putenv('CACHE_DRIVER=array');
putenv('CACHE_STORE=array');

require __DIR__ . '/../../../../../vendor/autoload.php';

// A worker that dies WHILE BOOTING used to exit 0 anyway: Kernel::bootstrap()
// installs Illuminate\Foundation\Bootstrap\HandleExceptions, whose CLI path
// renders an uncaught Throwable and lets the script fall off the end instead
// of calling exit(1) - measured, the exact same throw exits 255 without this
// bootstrap and 0 with it. That turned a worker crash into a silent, "exit 0"
// non-delivery the orchestrator's own exit-code check could never see. Both
// halves are needed: the try/catch around bootstrap() itself, and a real
// exception handler installed the instant it succeeds, in case a later
// bootstrapper (not this one) throws after re-registering error handling.
try {
    $app = require __DIR__ . '/../../../../../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
} catch (Throwable $e) {
    fwrite(STDERR, 'BOOT FAILED: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
}

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, 'UNCAUGHT: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
});

[$database, $userId, $agencyId, $diamonds, $epoch] = array_slice($argv, 1);

// The test's own private schema, named explicitly rather than inherited from an
// environment file a parallel agent may be pointing somewhere else.
config([
    'database.connections.mysql.database' => $database,
    // The wallet credit has to land inside this process for the orchestrator to
    // be able to read it back.
    'queue.default' => 'sync',
    // Belt and braces: the $_SERVER/$_ENV override above is what keeps BOOT
    // itself off the shared file cache; this keeps everything the rest of
    // this script reads/writes through Cache:: on the same in-process store,
    // so twenty workers never fight over one file cache directory for their
    // own work either.
    'cache.default' => 'array',
]);
Illuminate\Support\Facades\DB::purge('mysql');

Illuminate\Support\Facades\Cache::forever('host_agency', 1);

// Widen the window: every worker aims at the same few milliseconds, so the
// accruals genuinely overlap instead of queueing up by accident of start time.
usleep(random_int(0, 40000));

// One distinct delivery per worker: twenty separate gifts landing in the same
// few milliseconds, which is what this harness exists to simulate. A shared key
// would make nineteen of them no-ops and the whole proof vacuous.
$key = 'conc-' . getmypid() . '-' . uniqid('', true) . '-' . bin2hex(random_bytes(8));

try {
    app(Modules\Targets\Services\Earnings\UnitTargetLedger::class)->accrue(
        (int) $userId,
        (int) $agencyId,
        (int) $diamonds,
        (int) $epoch,
        Modules\Targets\Services\Earnings\UnitTargetLedger::SOURCE_GIFT,
        null,
        $key
    );
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

// EVERY WAY accrue() CAN DECLINE IS SILENT AND EXITS 0 - a closed epoch, a
// receipt it thinks it has already applied. A worker that declined and reported
// success turns a lost gift into "20 of 20 succeeded, and the total is short",
// which is a flake to read and a real incident to debug. The receipt is the
// proof the work was done, so the worker checks for its own.
$applied = Illuminate\Support\Facades\DB::table('unit_target_accruals')
    ->where('accrual_digest', Modules\Targets\Entities\UnitTargetAccrual::digestFor($key))
    ->exists();

if (! $applied) {
    fwrite(STDERR, sprintf(
        "accrual declined: key=%s epoch_passed=%d epoch_live=%d system=%s\n",
        $key,
        (int) $epoch,
        Modules\Targets\Services\Earnings\UnitTargetLedger::currentEpoch(),
        Modules\Targets\Services\Earnings\UnitTargetSystem::current()
    ));
    exit(3);
}

// the orchestrator used to trust "this
// process exited 0" as proof the accrual landed. It is not - a worker that
// died WHILE BOOTING (before a single line past this file's own try/catch)
// used to exit 0 too (see the HandleExceptions note above). A real, positive
// line on stdout - written only after $applied is confirmed true, above - is
// the only signal that actually means "this specific delivery is counted".
fwrite(STDOUT, 'OK ' . bin2hex(Modules\Targets\Entities\UnitTargetAccrual::digestFor($key)) . "\n");

exit(0);
