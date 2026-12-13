<?php

/**
 * One side of a race on a moved host's window (Modules\AgencyApp\Tests\Feature\Earnings\HostTransferCarryTest, the race cases). A real
 * process, released by the barrier, on the test's committed rows, at the test's frozen clock.
 *
 *   php host_transfer_race_worker.php confirm <level>                 - the confirm of that tier (ProcessTargetDiamonds)
 *   php host_transfer_race_worker.php move <userId> <toAgencyId>      - the user moved to that agency (the membership's changeUserAgency)
 *   php host_transfer_race_worker.php pass <userId> [options]         - the user's salary pass (HostEarningsService)
 *   php host_transfer_race_worker.php delete <agencyId> <toAgencyId> [options]  - the agency deleted, its members to that agency
 *   php host_transfer_race_worker.php delete-bd <bdId> <toBdId> [options]       - the BD deleted (the BD feature's), his agencies to that BD
 *   php host_transfer_race_worker.php settle <agencyId> [options]               - the agency's settling on its own (AccountForfeiters::run('agency'))
 *   php host_transfer_race_worker.php hold-user <userId> [options]              - that user's row held (FOR UPDATE) and let go, nothing written
 *   php host_transfer_race_worker.php own-agency <userId> [options]             - a host agency written for that user (the model: its observer's rule)
 *   php host_transfer_race_worker.php accept <userId> <inviteId> [options]      - that user accepts that agency's invitation (the app's door)
 *   php host_transfer_race_worker.php panel-move <userId> <toAgencyId> <adminId> [options] - the panel's "change agency" by that panel account
 *
 * Options, for a race whose two sides must meet where it matters (a race that never meets proves nothing, and a fixed sleep does not
 * make it meet on a busy machine: Adam 11-13, three lock mutants lived through the sleeps):
 *   --me=<file>        this side's connection id is written there before the barrier
 *   --hold-at=<table>  held right after its first locking read of that table, until the other side waits for a lock (seen by the
 *                      database, not guessed: information_schema), then it goes on
 *   --held=<file>      written once it is held there
 *   --other=<file>     the other side's --me file
 *   --start=<file>     starts only once that file is there (the other side holds)
 *   --hold-until=<file>  instead of --other: held until that file is there (the other side answered without waiting for this side: a NOWAIT read)
 *   --done=<file>      written once this side answered (DONE or EXC) and its transaction is over
 * A side that is never waited for, or never told to start, answers EXC (the race did not meet), never DONE.
 *
 * Prints DONE or EXC <exception class> <message>.
 */
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Carbon\Carbon::setTestNow(Carbon\Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));

$mode = $argv[1] ?? '';
$args = [];
$opts = [];
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$key, $value] = explode('=', substr($arg, 2), 2) + [1 => ''];
        $opts[$key] = $value;
    } else {
        $args[] = $arg;
    }
}

const RACE_MEET_MS = 30000;

/** whether that connection waits for a row lock now: InnoDB's own answer, or, without the PROCESS right, a statement running for a second */
function waitsForALock(int $connection): bool
{
    static $trx = true;
    if ($trx) {
        try {
            return (int) DB::selectOne("select count(*) as n from information_schema.innodb_trx where trx_mysql_thread_id = ? and trx_state = 'LOCK WAIT'", [$connection])->n > 0;
        } catch (QueryException) {
            $trx = false;
        }
    }

    return (int) DB::selectOne("select count(*) as n from information_schema.processlist where id = ? and command <> 'Sleep' and info is not null and time >= 1", [$connection])->n > 0;
}

function untilTheOtherWaits(string $otherFile): void
{
    // a quarter of a second apart: InnoDB refreshes what information_schema.innodb_trx shows only when it was not read for 0.1 s (read
    // every 20 ms it showed this side alone, for 30 s, while the other waited)
    for ($waited = 0; $waited < RACE_MEET_MS; $waited += 250) {
        usleep(250000);
        $other = is_file($otherFile) ? (int) file_get_contents($otherFile) : 0;
        if ($other > 0 && waitsForALock($other)) {
            return;
        }
    }
    throw new RuntimeException('the race did not meet: the other side never waited for a lock this side holds');
}

if (isset($opts['me'])) {
    file_put_contents($opts['me'], (string) DB::selectOne('select connection_id() as id')->id);
}
if (isset($opts['hold-at'])) {
    $held = false;
    DB::listen(function ($query) use (&$held, $opts) {
        if ($held || ! str_contains($query->sql, 'from `' . $opts['hold-at'] . '`') || ! str_contains($query->sql, 'for update')) {
            return;
        }
        $held = true;
        if (isset($opts['held'])) {
            file_put_contents($opts['held'], 'held');
        }
        if (isset($opts['hold-until'])) {
            for ($waited = 0; ! is_file($opts['hold-until']); $waited += 20) {
                if ($waited >= RACE_MEET_MS) {
                    throw new RuntimeException('the race did not meet: the other side never answered while this side held');
                }
                usleep(20000);
            }

            return;
        }
        untilTheOtherWaits($opts['other']);
    });
}
if (in_array($mode, ['delete', 'delete-bd', 'settle'], true) && ! App\Support\FeatureCalls::has('wallet.record_forfeit')) {
    // the profit line of what is deleted is taken in memory (the wallet's own is its test's)
    App\Support\FeatureCalls::register('wallet.record_forfeit', 'wallet', fn (...$a) => 'qa');
}

try {
    if ($mode === 'confirm') {
        $target = Modules\AgencyApp\Entities\Target::query()->where('level', (int) $args[0])->orderByDesc('id')->firstOrFail();
        Tests\Support\TwoProcessRace::arrive();
        (new Modules\AgencyApp\Jobs\ProcessTargetDiamonds($target))->handle();
    } elseif ($mode === 'move') {
        $user = App\Models\User::query()->findOrFail((int) $args[0]);
        Tests\Support\TwoProcessRace::arrive();
        for ($waited = 0; isset($opts['start']) && ! is_file($opts['start']); $waited += 20) {
            if ($waited >= RACE_MEET_MS) {
                throw new RuntimeException('the race did not meet: the other side never held');
            }
            usleep(20000);
        }
        DB::transaction(fn () => app(Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, (int) $args[1], 1));
    } elseif ($mode === 'panel-move') {
        // the panel's "change agency" (ChangeAgencyAction::handle), signed in as that panel account
        $user = App\Models\User::query()->findOrFail((int) $args[0]);
        auth('admin')->setUser(App\Models\Admin::query()->findOrFail((int) $args[2]));
        Tests\Support\TwoProcessRace::arrive();
        for ($waited = 0; isset($opts['start']) && ! is_file($opts['start']); $waited += 20) {
            if ($waited >= RACE_MEET_MS) {
                throw new RuntimeException('the race did not meet: the other side never held');
            }
            usleep(20000);
        }
        (new Modules\AgencyApp\Actions\ChangeAgencyAction())->handle($user, new Illuminate\Http\Request(['agency_ids' => (int) $args[1]]));
    } elseif ($mode === 'accept') {
        // the app's request, signed in as that user: the service reads him from the request (get_user), so it is the app's door as it is
        $user = App\Models\User::query()->findOrFail((int) $args[0]);
        $request = Illuminate\Http\Request::create('/api/action-invite-agency', 'POST', ['invite_id' => (int) $args[1], 'status' => 1]);
        // bound first: binding the request again sets its user resolver back to the auth guards' (AuthServiceProvider's rebinding)
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $user);
        Tests\Support\TwoProcessRace::arrive();
        for ($waited = 0; isset($opts['start']) && ! is_file($opts['start']); $waited += 20) {
            if ($waited >= RACE_MEET_MS) {
                throw new RuntimeException('the race did not meet: the other side never held');
            }
            usleep(20000);
        }
        app(Modules\AgencyApp\Services\Domain\AgencyHostInviteService::class)->inviteAction($request);
    } else {
        $user = $mode === 'pass' ? App\Models\User::query()->findOrFail((int) $args[0]) : null;
        Tests\Support\TwoProcessRace::arrive();
        for ($waited = 0; isset($opts['start']) && ! is_file($opts['start']); $waited += 20) {
            if ($waited >= RACE_MEET_MS) {
                throw new RuntimeException('the race did not meet: the other side never held');
            }
            usleep(20000);
        }
        match ($mode) {
            'pass' => (new Modules\AgencyApp\Services\Earnings\HostEarningsService($user, month: 9, year: 2026))->calculateTarget(9, 2026),
            'delete' => app(Modules\AgencyApp\Services\Agencies\AgencyDeletion::class)->delete((int) $args[0], (int) $args[1]),
            'delete-bd' => app(Modules\Bd\Services\BdDeletion::class)->delete((int) $args[0], (int) $args[1]),
            'settle' => DB::transaction(fn () => app(App\Support\Account\AccountForfeiters::class)->run('agency', (int) $args[0])),
            'hold-user' => DB::transaction(fn () => DB::table('users')->where('id', (int) $args[0])->lockForUpdate()->value('id')),
            'own-agency' => DB::transaction(fn () => (new Modules\AgencyApp\Entities\Agency())->forceFill(['name' => 'QA-RACE-OWN-' . uniqid(), 'type' => 1, 'app_owner_id' => (int) $args[0], 'phone' => '1', 'phone_code' => '+20', 'status' => 1, 'country_id' => null])->save()),
            default => throw new RuntimeException('unknown mode'),
        };
    }
    echo "DONE\n";
} catch (Throwable $e) {
    // the cause too: a settling wraps any error of the database (a deadlock among them) in its own refusal
    $cause = $e->getPrevious() !== null ? ' <- ' . get_class($e->getPrevious()) . ' ' . substr(preg_replace('/\s+/', ' ', $e->getPrevious()->getMessage()), 0, 600) : '';
    echo 'EXC ' . get_class($e) . ' ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160) . $cause . "\n";
}
if (isset($opts['done'])) {
    // this side answered and its transaction is over: a side held until it (--hold-until) goes on
    file_put_contents($opts['done'], 'done');
}
