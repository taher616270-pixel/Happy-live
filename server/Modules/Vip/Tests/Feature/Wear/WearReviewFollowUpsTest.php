<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Modules\Mall\Services\PackService;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Repositories\UserVipRepository;
use Tests\TestCase;

/**
 * #607, Mariam's review: items 2 (the VIP center's switch for the types nobody wears), 7 (worn_at on first wear, the
 * deadlock that must reach the caller), 8 (a swallowed wear is counted and reported) and the sweep's rule for a pack that
 * was never opened (one rule for the reader, wear() and the sweep).
 */
class WearReviewFollowUpsTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_worn_pack_that_was_never_opened_is_not_held_by_the_reader_nor_by_the_sweep',
        'test_the_sweep_is_not_scheduled_unless_a_client_switches_it_on',
        'test_the_sweep_prints_the_count_of_swallowed_wears',
    ];

    use DatabaseTransactions;

    /** @var array{0: bool, 1: int} when [true, code] the Pack::updating hook throws a QueryException with that driver code */
    private static array $failNextUpdate = [false, 0];

    /** @var list<\Throwable> what report() was handed (a fake handler replaces the real one in the tests that look) */
    private array $reported = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        Cache::flush();
        self::$failNextUpdate = [false, 0];
        // the app (and its event dispatcher) is rebuilt for every test, so the hook is registered every time; inert until armed
        Pack::updating(function () {
            [$armed, $code] = self::$failNextUpdate;
            if ($armed) {
                self::$failNextUpdate = [false, 0];
                $pdo = new \PDOException('SQLSTATE[40001]: simulated');
                $pdo->errorInfo = ['40001', $code, 'simulated'];
                throw new QueryException('mysql', 'update packs set x = 1', [], $pdo);
            }
        });
    }

    protected function tearDown(): void
    {
        // an armed hook must never outlive its test: the next class in the same process would meet a failing Pack update
        self::$failNextUpdate = [false, 0];
        Cache::flush();
        parent::tearDown();
    }

    /** Swap the exception handler for one that only records what report() receives. */
    private function recordReports(): void
    {
        $this->reported = [];
        $test = $this;
        $this->app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, new class($test) implements \Illuminate\Contracts\Debug\ExceptionHandler {
            public function __construct(private $test)
            {
            }

            public function report(\Throwable $e): void
            {
                $this->test->pushReported($e);
            }

            public function shouldReport(\Throwable $e): bool
            {
                return true;
            }

            public function render($request, \Throwable $e)
            {
                throw $e;
            }

            public function renderForConsole($output, \Throwable $e): void
            {
                throw $e;
            }
        });
    }

    public function pushReported(\Throwable $e): void
    {
        $this->reported[] = $e;
    }

    private function assertReported(string $class): void
    {
        $this->assertNotEmpty(array_filter($this->reported, fn ($e) => $e instanceof $class), "report() was not handed a {$class}");
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'WEARFU', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function pack(User $user, int $type, array $extra = []): Pack
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'WEARFU-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => 0, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    private function vipParent(User $user, array $extra = []): int
    {
        return (int) DB::table('users_vips')->insertGetId($extra + [
            'user_id' => $user->id, 'vip_id' => 1, 'expire' => time() + 86400 * 20, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ───────────── item 3: slot 28 (profile frame) goes through the writer ─────────────

    public function test_taking_off_the_profile_frame_goes_through_the_writer_and_only_for_a_frame(): void
    {
        $user = $this->user();
        $frame = $this->pack($user, 28, ['is_used' => 1, 'worn_at' => now()->subHour()]);
        $bubble = $this->pack($user, 5, ['is_used' => 1]);
        $service = app(PackService::class);

        $this->assertFalse($service->updateDress($user, 28, $bubble->id), 'a pack of another type is not what the user asked to take off');
        $this->assertSame(1, (int) DB::table('packs')->where('id', $bubble->id)->value('is_used'));

        $this->assertTrue($service->updateDress($user, 28, $frame->id));
        $this->assertSame(0, (int) DB::table('packs')->where('id', $frame->id)->value('is_used'));
    }

    // ───────────── item 7: W5 worn_at, W6 the deadlock reaches the caller ─────────────

    public function test_the_first_wear_stamps_worn_at(): void
    {
        $user = $this->user();
        $unopened = $this->pack($user, 6, ['using' => 0, 'expire' => null, 'days' => 5]);
        $this->assertNull($unopened->worn_at);

        app(WearService::class)->wear($user, $unopened, WearSource::Bag);

        $row = DB::table('packs')->where('id', $unopened->id)->first();
        $this->assertNotNull($row->worn_at, 'the first wear must say when it happened: the newest wear wins by this column');
        $this->assertSame(1, (int) $row->using);
        $this->assertGreaterThan(time(), (int) $row->expire, 'and its clock started');
    }

    /** @return array<string, array{0:int}> */
    public static function deadlockCodes(): array
    {
        return ['deadlock 1213' => [1213], 'lock wait timeout 1205' => [1205]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('deadlockCodes')]
    public function test_a_deadlock_or_lock_wait_under_a_grant_reaches_the_caller(int $code): void
    {
        $user = $this->user();
        $pack = $this->pack($user, 5);
        self::$failNextUpdate = [true, $code];

        try {
            app(WearService::class)->wearQuietly($user, $pack, WearSource::Gift);
            $this->fail('the whole transaction was rolled back by the deadlock: the caller must be told');
        } catch (QueryException $e) {
            $this->assertSame($code, (int) $e->errorInfo[1]);
        }
        $this->assertSame(0, (int) Cache::get(WearService::QUIET_FAILURES_KEY, 0), 'a rethrown failure is not a swallowed one');
    }

    public function test_any_other_query_error_under_a_grant_is_swallowed_counted_and_reported(): void
    {
        $this->recordReports();
        $user = $this->user();
        $pack = $this->pack($user, 5);
        self::$failNextUpdate = [true, 1062];   // a duplicate key, say: not a lock problem

        $this->assertNull(app(WearService::class)->wearQuietly($user, $pack, WearSource::Gift));

        $this->assertSame(1, (int) Cache::get(WearService::QUIET_FAILURES_KEY));
        $this->assertSame(1, (int) Cache::get(WearService::QUIET_FAILURES_KEY . ':' . now()->format('Ymd')));
        $this->assertReported(QueryException::class);
    }

    // ───────────── item 8: a swallowed wear is counted and reported ─────────────

    public function test_a_wear_that_cannot_happen_is_counted_and_reported_not_only_logged(): void
    {
        $this->recordReports();
        $user = $this->user();
        $ended = $this->pack($user, 5, ['expire' => time() - 100]);

        $this->assertNull(app(WearService::class)->wearQuietly($user, $ended, WearSource::Gift));
        $this->assertNull(app(WearService::class)->wearQuietly($user, $ended, WearSource::Gift));

        $this->assertSame(2, (int) Cache::get(WearService::QUIET_FAILURES_KEY));
        $this->assertReported(\Modules\Mall\Services\Wear\WearException::class);
    }

    public function test_the_sweep_prints_the_count_of_swallowed_wears(): void
    {
        Cache::put(WearService::QUIET_FAILURES_KEY, 7, now()->addDay());

        $this->artisan('wear:reconcile --limit=1 --type=5')->expectsOutputToContain('swallowed')->assertExitCode(0);
    }

    // ───────────── item 5-b: the sweep is scheduled ─────────────

    /** What the inventory registers on the schedule under the current config. */
    private function scheduledSweeps(): \Illuminate\Support\Collection
    {
        $schedule = new \Illuminate\Console\Scheduling\Schedule();
        \Modules\Mall\Providers\MallServiceProvider::registerSchedule($schedule);

        return collect($schedule->events())->filter(fn ($e) => str_contains((string) $e->command, 'wear:reconcile'));
    }

    public function test_the_sweep_is_not_scheduled_unless_a_client_switches_it_on(): void
    {
        $this->assertFalse(config('wear.reconcile_schedule_enabled'), 'closed by default: the first --apply rewrites real rows');
        $this->assertCount(0, $this->scheduledSweeps());
        $this->assertStringNotContainsString('wear:reconcile', $this->artisanOutput('schedule:list'));
    }

    public function test_the_hourly_sweep_is_scheduled_once_it_is_switched_on(): void
    {
        config(['wear.reconcile_schedule_enabled' => true]);

        $events = $this->scheduledSweeps();
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertStringContainsString('--only-expired', (string) $event->command);
        $this->assertStringContainsString('--apply', (string) $event->command);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function artisanOutput(string $command): string
    {
        \Illuminate\Support\Facades\Artisan::call($command);

        return \Illuminate\Support\Facades\Artisan::output();
    }

    // ───────────── one rule for "never opened": reader, wear() and the sweep ─────────────

    public function test_a_worn_pack_that_was_never_opened_is_not_held_by_the_reader_nor_by_the_sweep(): void
    {
        $user = $this->user();
        $unopened = $this->pack($user, 6, ['is_used' => 1, 'using' => 0, 'expire' => null, 'days' => 5]);
        DB::table('users')->where('id', $user->id)->update(['dress_3' => $unopened->target_id]);

        // the rule the reader and WearService::worn use
        $this->assertFalse(\Modules\Mall\Services\Wear\PackEligibility::holdsItem($unopened, false));
        $this->assertNull(app(WearService::class)->worn($user, 6));

        // the sweep must reach the same verdict: the column points at something that is not held, so this user is a candidate
        $csv = sys_get_temp_dir() . '/wear-nullrule-' . uniqid() . '.csv';
        $this->artisan('wear:reconcile', ['--only-expired' => true, '--type' => [6], '--csv' => $csv])->assertExitCode(0);
        $rows = array_map('str_getcsv', file($csv, FILE_IGNORE_NEW_LINES));
        @unlink($csv);
        $mine = array_filter($rows, fn ($r) => ($r[0] ?? null) == $user->id);
        $this->assertCount(1, $mine, 'the sweep treated an unopened pack as held and skipped a user the reader says wears nothing');

        // and applying it clears the column but opens no clock
        $this->artisan('wear:reconcile --only-expired --apply --type=6')->assertExitCode(0);
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('dress_3'));
        $this->assertNull(DB::table('packs')->where('id', $unopened->id)->value('expire'));
    }

    public function test_wear_still_accepts_an_unopened_pack_and_opens_its_clock(): void
    {
        $user = $this->user();
        $unopened = $this->pack($user, 6, ['using' => 0, 'expire' => null, 'days' => 5]);

        $this->assertTrue(\Modules\Mall\Services\Wear\PackEligibility::holdsItem($unopened, true));
        app(WearService::class)->wear($user, $unopened, WearSource::Bag);

        $this->assertNotNull(DB::table('packs')->where('id', $unopened->id)->value('expire'));
        $this->assertSame((int) $unopened->target_id, (int) DB::table('users')->where('id', $user->id)->value('dress_3'));
    }

    /** #732 (owner: no item is for ever; reverses #650's "days 0 = permanent at first wear"): the first wear of such a pack is refused. */
    public function test_a_legacy_never_opened_pack_with_no_days_is_refused_not_made_permanent(): void
    {
        $user = $this->user();
        $legacy = $this->pack($user, 4, ['expire' => null, 'days' => 0, 'using' => 0]);

        $this->assertTrue(\Modules\Mall\Services\Wear\PackEligibility::holdsItem($legacy, true), 'wear accepts it (the bag always did)');
        $this->assertFalse(\Modules\Mall\Services\Wear\PackEligibility::holdsItem($legacy, false), 'but it is not WORN until it is opened');

        $this->expectException(\Modules\Mall\Services\Wear\WearException::class);
        try {
            app(WearService::class)->wear($user, $legacy, WearSource::Bag);
        } finally {
            $row = DB::table('packs')->where('id', $legacy->id)->first();
            $this->assertSame(0, (int) $row->is_used);
            $this->assertNull($row->expire, 'not opened, not permanent');
        }
    }

    /** @return array<string, array{0:int}> */
    public static function typesWithAClock(): array
    {
        return ['frame 4' => [4], 'bubble 5' => [5], 'wabble 12' => [12]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('typesWithAClock')]
    public function test_a_pack_flagged_using_but_with_no_expire_gets_its_clock_when_worn(int $type): void
    {
        $user = $this->user();
        $permanent = $this->pack($user, $type, ['using' => 1, 'expire' => null, 'days' => 0]);
        $timed = $this->pack($user, $type, ['using' => 1, 'expire' => null, 'days' => 7]);
        $svc = app(WearService::class);

        $svc->wear($user, $timed, WearSource::Bag);
        $row = DB::table('packs')->where('id', $timed->id)->first();
        $this->assertNotNull($row->expire, 'worn with no expire: the reader says not held while the column says on');
        $this->assertEqualsWithDelta(time() + 7 * 86400, (int) $row->expire, 5);

        try {
            $svc->wear($user, $permanent->refresh(), WearSource::Bag);
            $this->fail('#732: a pack with no days is not opened into a permanent one');
        } catch (\Modules\Mall\Services\Wear\WearException) {
            $this->assertNull(DB::table('packs')->where('id', $permanent->id)->value('expire'));
        }

        $worn = $svc->worn($user, $type);
        $this->assertSame($timed->id, $worn?->id, 'the reader and the writer agree on what is worn: the one with a clock');
    }
}
