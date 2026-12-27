<?php

namespace Modules\AgencyApp\Tests\Feature\Earnings;

use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Services\Earnings\LadderChangeSettlement;
use Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService;
use Modules\AgencyApp\Services\Earnings\TargetLadderCounterReset;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\Targets\Tests\Concerns\PurgesTargetsTable;

/**
 * A host moved to another agency inside a month carries his progress (owner 11-13): the diamonds of his window go on from where they were,
 * what went down stays where it went, and what comes after goes to the new agency. Youssef's rule over all of it: moving never changes what
 * the host, the agencies and the BDs are paid in total against staying where he was.
 *
 * Every figure is a literal of the ladder below (absolute dollars, one ladder for every agency): 100k -> host 70 / agency 7 / BD 3.5,
 * 200k -> 150 / 15 / 7.5, 300k -> 240 / 24 / 12. The salary pass is the real engine, the moves the real membership code, the confirm the
 * real job; the rows are committed (the observer credits the wallets after the commit) and removed at the end.
 */
class HostTransferCarryTest extends AgencyRegressionTestCase
{
    use PurgesTargetsTable;

    private const LADDER = [
        ['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 3.5, 'hours' => 0, 'days' => 0],
        ['diamonds' => 200000, 'usd' => 150, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 7.5, 'hours' => 0, 'days' => 0],
        ['diamonds' => 300000, 'usd' => 240, 'host_usd' => 240, 'agency_usd' => 24, 'bd_usd' => 12, 'hours' => 0, 'days' => 0],
    ];

    private ?array $savedCalls = null;

    /** @var list<int> */
    private array $agencies = [];

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['targets', 'target_generations', 'user_target_earnings', 'agency_target_earnings', 'monthly_diamond_receives', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
        $this->purgeTargetsTable();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::forever('host_agency', 1);
        foreach (['diamonds' => '100', 'hours' => '0', 'days' => '0', TargetDiamondsRateService::KEY => '1000', 'zones_coins' => '1000', 'agency_target_period' => 'monthly'] as $key => $value) {
            DB::table('settings')->where('key', $key)->delete();
            DB::table('settings')->insert(['key' => $key, 'value' => $value]);
            Cache::forget($key);
        }
        Carbon::setTestNow(Carbon::create(2026, 9, 18, 12, 0, 0, 'UTC'));
        // the registry is static: what this class changes is put back in tearDown
        $this->savedCalls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        if (! FeatureCalls::has('bd.installed')) {
            FeatureCalls::register('bd.installed', 'agencies', fn (): bool => true);
        }
        TargetGeneration::startNew(self::LADDER, Carbon::create(2026, 1, 1));
    }

    protected function tearDown(): void
    {
        if ($this->savedCalls !== null) {
            (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        }
        Carbon::setTestNow();
        Cache::flush();
        foreach ($this->users as $id) {
            foreach (['user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies', 'wallet_logs', 'users_wallets', 'target_ladder_diamond_offsets'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('user_id', $id)->delete();
                }
            }
            DB::table('users')->where('id', $id)->delete();
        }
        foreach ($this->agencies as $id) {
            foreach (['agency_wallet_logs', 'agency_wallets', 'agency_target_earnings'] as $table) {
                DB::table($table)->where('agency_id', $id)->delete();
            }
            DB::table('agencies')->where('id', $id)->delete();
        }
        foreach (array_filter([$this->bdId, ...$this->otherBds]) as $bd) {
            DB::table('bd_agency_host_earnings')->where('bd_id', $bd)->delete();
            DB::table('bd_monthly_earnings')->where('bd_id', $bd)->delete();
            DB::table('admin_users')->where('id', $bd)->delete();
        }
        $this->purgeTargetsTable();
        parent::tearDown();
    }

    private ?int $bdId = null;

    /** @var list<int> the BDs a test makes besides bd() */
    private array $otherBds = [];

    /** a real BD (the BD's line of each earning is written for the BD the agency names, under its lock) */
    private function bd(): int
    {
        return $this->bdId ??= (int) DB::table('admin_users')->insertGetId([
            'password' => bcrypt('x'), 'name' => 'QA transfer BD', 'type' => 'bd', 'app_id' => null, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function agency(bool $withBd = true): int
    {
        $id = $this->insertAgency(['status' => 1, 'bd_id' => $withBd ? $this->bd() : 0]);
        $this->agencies[] = $id;

        return $id;
    }

    private function host(int $agency, int $days = 0): User
    {
        $host = $this->makeUser(['agency_id' => $agency, 'type_user' => 1, 'monthly_days' => $days]);
        $this->users[] = (int) $host->id;
        UsersJoinedAgency::create(['agency_id' => $agency, 'user_id' => $host->id, 'type' => UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => Carbon::now()->subMonths(2)]);

        return $host;
    }

    private function counter(User $host, int $agency, int $diamonds): void
    {
        MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 9, 'year' => 2026], ['monthly_diamond_received' => $diamonds]);
    }

    private function pass(User $host): void
    {
        (new HostEarningsService($host->fresh(), month: 9, year: 2026))->calculateTarget(9, 2026);
    }

    private function move(User $host, int $to): void
    {
        $user = $host->fresh();
        DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $to, 1));
    }

    /** the money of the host's rows: [host, agency, bd], all agencies, or one */
    private function paid(User $host, ?int $agency = null): array
    {
        $rows = UserTargetEarning::query()->where('user_id', $host->id)->when($agency, fn ($q) => $q->where('user_agency_id', $agency))->get();

        return [round((float) $rows->sum('earning_usd'), 4), round((float) $rows->sum('agency_earning_usd'), 4), round((float) $rows->sum('bd_commission_usd'), 4)];
    }

    private function confirm(int $level): void
    {
        $target = Target::query()->where('level', $level)->orderByDesc('id')->firstOrFail();
        (new ProcessTargetDiamonds($target))->handle();
    }

    private function ladderChange(array $ladder): void
    {
        DB::transaction(function () use ($ladder) {
            $affected = LadderChangeSettlement::closeOpenTieredWindowsForLadderChange();
            TargetGeneration::startNew($ladder, Carbon::now());
            TargetLadderCounterReset::apply($affected, Carbon::now(), 'monthly');
        });
    }

    /** 1 (and 10): A reached 100k, the host moved to B, B brings him to 200k: the window is paid once, split where it was earned */
    public function test_a_move_pays_the_window_once_split_where_it_was_earned(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);

        $this->assertSame([150.0, 15.0, 7.5], $this->paid($host), 'the 200k tier, once');
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host, $a), 'A keeps the 100k tier it paid');
        $this->assertSame([80.0, 8.0, 4.0], $this->paid($host, $b), 'B pays what came after');
        $this->assertSame('transferred', UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('closed_by'));
        $sum = (float) DB::table('agency_target_earnings')->whereIn('agency_id', [$a, $b])->where('month', 9)->where('year', 2026)->sum('earning_usd');
        $this->assertEqualsWithDelta(15.0, $sum, 0.0001, 'the two agencies\' months hold the tier\'s agency share once');
    }

    /** 2: moved and nothing more: the new row pays nothing, and nothing goes negative */
    public function test_a_move_with_nothing_after_it_pays_nothing(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);

        $this->assertSame([0.0, 0.0, 0.0], $this->paid($host, $b));
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host));
        $this->assertEquals(100000, (float) UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->value('carried_diamonds'));
    }

    /** 3: A -> B -> A: A's first row is not reopened, the new one in A deducts what A and B paid */
    public function test_back_to_the_first_agency_the_old_row_stays_closed_and_nothing_is_paid_twice(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);
        $this->move($host, $a);
        $this->counter($host, $a, 200000);
        $this->pass($host);

        $this->assertSame([240.0, 24.0, 12.0], $this->paid($host), '300k in the window, once');
        $this->assertSame(2, UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->count(), 'a new row in A, the old one stays');
        $this->assertSame('transferred', UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->orderBy('id')->value('closed_by'));
    }

    /** 4: A -> B -> C: C carries A's 100k and B's own 100k, B's carried 100k is not counted twice */
    public function test_a_second_move_carries_each_agency_once(): void
    {
        [$a, $b, $c] = [$this->agency(), $this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);
        $this->move($host, $c);
        $this->counter($host, $c, 100000);
        $this->pass($host);

        $row = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $c)->firstOrFail();
        $this->assertEquals(200000, (float) $row->carried_diamonds, 'A 100k + B\'s own 100k (B\'s row counted 200k, 100k of it carried)');
        $this->assertEquals(300000, (float) $row->achieved_diamond);
        $this->assertSame([90.0, 9.0, 4.5], $this->paid($host, $c), '300k tier less 150 / 15 / 7.5 paid in A and B');
        $this->assertSame([240.0, 24.0, 12.0], $this->paid($host));
    }

    /** 5 and 12: a ladder change before or after the move pays exactly what staying put pays (one cut for the pay and the diamonds) */
    public function test_a_ladder_change_and_a_move_pay_what_staying_put_pays(): void
    {
        $newLadder = [
            ['diamonds' => 100000, 'usd' => 80, 'host_usd' => 80, 'agency_usd' => 8, 'bd_usd' => 4, 'hours' => 0, 'days' => 0],
            ['diamonds' => 200000, 'usd' => 160, 'host_usd' => 160, 'agency_usd' => 16, 'bd_usd' => 8, 'hours' => 0, 'days' => 0],
        ];

        // staying put: 100k, the ladder changes, 100k more
        $a = $this->agency();
        $stays = $this->host($a);
        $this->counter($stays, $a, 100000);
        $this->pass($stays);
        $this->ladderChange($newLadder);
        $this->counter($stays, $a, 200000);
        $this->pass($stays);
        $staying = $this->paid($stays);
        $this->assertSame([150.0, 15.0, 7.5], $staying, 'the control: 70 before the change, 80 of the new ladder after it');

        // the ladder changes in A, then the host moves to B and earns 100k there
        $this->purgeTargetsTable();
        TargetGeneration::startNew(self::LADDER, Carbon::create(2026, 1, 1));
        [$a2, $b2] = [$this->agency(), $this->agency()];
        $before = $this->host($a2);
        $this->counter($before, $a2, 100000);
        $this->pass($before);
        $this->ladderChange($newLadder);
        $this->move($before, $b2);
        $this->counter($before, $b2, 100000);
        $this->pass($before);
        $this->assertSame($staying, $this->paid($before), 'the ladder changed in A, then the move: as staying put');

        // the host moves first, then the ladder changes, then he earns 100k in B
        $this->purgeTargetsTable();
        TargetGeneration::startNew(self::LADDER, Carbon::create(2026, 1, 1));
        [$a3, $b3] = [$this->agency(), $this->agency()];
        $after = $this->host($a3);
        $this->counter($after, $a3, 100000);
        $this->pass($after);
        $this->move($after, $b3);
        $this->pass($after);
        $this->ladderChange($newLadder);
        $this->counter($after, $b3, 100000);
        $this->pass($after);
        $this->assertSame($staying, $this->paid($after), 'the move, then the ladder change: as staying put');

        // and a move with no ladder change is staying put too
        $this->purgeTargetsTable();
        TargetGeneration::startNew(self::LADDER, Carbon::create(2026, 1, 1));
        [$a4, $b4] = [$this->agency(), $this->agency()];
        $moved = $this->host($a4);
        $this->counter($moved, $a4, 100000);
        $this->pass($moved);
        $this->move($moved, $b4);
        $this->counter($moved, $b4, 100000);
        $this->pass($moved);
        $still = $this->host($a4);
        $this->counter($still, $a4, 200000);
        $this->pass($still);
        $this->assertSame($this->paid($still), $this->paid($moved), 'no ladder change: the moved host is paid what the one who stayed is');
    }

    /** 6: the confirm takes the tier from the carried diamonds first; the next row earns a tier from new diamonds in full, as staying put */
    public function test_the_confirm_consumes_the_carried_diamonds_and_the_next_tier_is_earned_again_as_staying_put(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);
        $this->confirm(1);

        $consumed = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->firstOrFail();
        $this->assertSame('target_consumed', $consumed->closed_by);
        $this->assertEquals(100000, (float) $consumed->consumed_carried_diamonds, 'the tier came out of the carried diamonds');
        $this->assertEquals(0, (float) DB::table('monthly_diamond_receives')->where('user_id', $host->id)->where('agency_id', $b)->value('monthly_diamond_received'), 'B\'s counter was not touched');

        $this->counter($host, $b, 100000);
        $this->pass($host);
        $this->pass($host);
        $this->assertSame([140.0, 14.0, 7.0], $this->paid($host), 'the 100k tier twice: once before the confirm, once from the new 100k');

        // the same months for a host who never moved
        $still = $this->host($a);
        $this->counter($still, $a, 100000);
        $this->pass($still);
        $this->confirm(1);
        $this->counter($still, $a, 100000);
        $this->pass($still);
        $this->assertSame($this->paid($still), $this->paid($host), 'moving changes nothing');
    }

    /** 6b: carried diamonds that do not reach the tier with this agency's: nothing consumed, the row stays open */
    public function test_a_tier_not_reached_with_the_carried_diamonds_is_not_consumed(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);
        // the carried 100k already consumed once (as by an earlier confirm), so the carry no longer reaches the tier
        UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->update(['consumed_carried_diamonds' => 50000]);
        $this->confirm(1);

        $row = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->firstOrFail();
        $this->assertSame(0, (int) $row->is_finished, 'open: 50k carried and 0 in B do not make 100k');
        $this->assertEquals(50000, (float) $row->consumed_carried_diamonds, 'nothing more consumed');
    }

    /** 7: the days are personal: the new agency reads them as if he had been there all month, never his days twice */
    public function test_the_days_are_counted_once_as_if_he_was_there_all_month(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a, 5);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->assertSame(5, (int) $host->fresh()->monthly_days, 'an admin move does not touch the personal days');
        $this->counter($host, $b, 100000);
        $this->pass($host);

        $inA = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->firstOrFail();
        $inB = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->firstOrFail();
        // the days are read for the host, not for the agency (monthly_days, or the mic days of the window where the voice rooms are installed):
        // B reads exactly the days A read, as if he had been in B since the 1st - never A's and B's added
        $this->assertSame((int) $inA->achieved_days, (int) $inB->achieved_days, 'the same personal days, counted once');
        $this->assertSame(0, (int) $inB->carried_diamonds > 0 ? 0 : 1, 'the control: B did carry the window');
    }

    /** 8: from an agency with no BD to one with a BD: the new BD is paid only for what came after */
    public function test_a_new_bd_is_not_paid_for_progress_made_without_one(): void
    {
        [$a, $b] = [$this->agency(false), $this->agency(true)];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->assertSame([70.0, 7.0, 0.0], $this->paid($host, $a), 'no BD in A');
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);

        $this->assertSame([80.0, 8.0, 4.0], $this->paid($host, $b), 'the BD of B: 7.5 less the 3.5 the 100k tier owed a BD A did not have');
    }

    /** 11: the transfer closes every open row of the host in the agency he leaves, locked, as transferred */
    public function test_the_move_closes_every_open_row_of_the_agency_as_transferred(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        // a second open row of the month in A (another period's, or a duplicate)
        $first = UserTargetEarning::query()->where('user_id', $host->id)->firstOrFail();
        DB::table('user_target_earnings')->insert(array_merge(array_diff_key($first->getAttributes(), ['id' => 1, 'open_key' => 1]), ['period_type' => 'weekly', 'earning_usd' => 0, 'agency_earning_usd' => 0, 'bd_commission_usd' => 0]));
        $this->move($host, $b);

        $this->assertSame(['transferred', 'transferred'], UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->orderBy('id')->pluck('closed_by')->all());
    }

    /** 5b: the ladder change turns the window's transferred rows into ladder_changed ones (one of the two layers of the cut, on its own) */
    public function test_a_ladder_change_turns_the_windows_transferred_rows_over(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->ladderChange(self::LADDER);

        $this->assertSame(UserTargetEarning::CLOSED_BY_TARGET_LADDER_CHANGED, UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('closed_by'));
    }

    /** 5c: the cut on its own: a transferred row older than the window's last ladder change carries nothing, however it stayed transferred */
    public function test_a_transferred_row_before_the_last_ladder_change_carries_nothing(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);
        $this->ladderChange(self::LADDER);
        // a row the settlement did not turn over (written before it did): the cut alone keeps it out
        UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->update(['closed_by' => UserTargetEarning::CLOSED_BY_TRANSFERRED]);
        $start = (string) UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('period_start');

        $carry = \Modules\AgencyApp\Services\Earnings\HostTransferCarry::of((int) $host->id, $b, 'monthly', Carbon::parse($start)->format('Y-m-d'), false);

        $this->assertSame([0.0, ['host' => '0', 'agency' => '0', 'bd' => '0'], 0], [$carry['diamonds'], $carry['paid'], $carry['rows']]);
    }

    /** 8b: from an agency with no BD to another with none: the BD share stays 0, never below it */
    public function test_no_bd_on_either_side_pays_no_bd_and_nothing_goes_negative(): void
    {
        [$a, $b] = [$this->agency(false), $this->agency(false)];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);

        $this->assertSame([80.0, 8.0, 0.0], $this->paid($host, $b), 'the 200k tier less A\'s 100k, and no BD (the 3.5 a BD would have had in A is owed by nobody)');
        $this->assertSame(0, UserTargetEarning::query()->where('user_id', $host->id)->where(fn ($q) => $q->where('earning_usd', '<', 0)->orWhere('agency_earning_usd', '<', 0)->orWhere('bd_commission_usd', '<', 0))->count());
    }

    /** 13: a pass that started before the move and writes after it gives up: the host is no longer in the agency it priced */
    public function test_a_pass_overtaken_by_a_move_gives_up_and_writes_nothing(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $service = new HostEarningsService($host->fresh(), month: 9, year: 2026);
        $moved = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$moved, $host, $b) {
            // the move commits right before the pass locks the user to write
            if (! $moved && str_contains($sql, 'from `users`') && str_contains($sql, 'for update')) {
                $moved = true;
                $this->move($host, $b);
            }
        });

        $gaveUp = false;
        try {
            $service->calculateTarget(9, 2026);
        } catch (\Modules\AgencyApp\Services\Earnings\DiamondsConsumedDuringEarningPass) {
            $gaveUp = true;
        }

        $this->assertTrue($moved, 'the pass locked the user');
        $this->assertTrue($gaveUp, 'the pass gave up');
        $this->assertSame(0, UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->where('is_finished', 0)->count(), 'no open row left in A');
    }

    /** 9d: the confirm holds the user and the carried rows until it commits: a move (users) or another writer of the carry waits for it */
    public function test_the_confirm_holds_the_user_and_the_carried_rows(): void
    {
        [$host, $a] = $this->movedWithACarry();
        $rowInA = (int) UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('id');
        $c = config('database.connections.mysql');
        $other = new \PDO('mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';dbname=' . $c['database'], $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $other->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $waits = fn (string $sql, int $id): bool => (function () use ($other, $sql, $id): bool {
            try {
                $other->prepare($sql)->execute([$id]);

                return false;
            } catch (\PDOException $e) {
                return str_contains($e->getMessage(), 'Lock wait timeout');
            }
        })();
        $held = null;
        DB::listen(function ($query) use (&$held, $waits, $host, $rowInA) {
            // the confirm is about to commit the consumed row: what it read must still be held
            if ($held === null && str_starts_with(strtolower(ltrim($query->sql)), 'update `user_target_earnings`')) {
                $held = [
                    'user' => $waits('UPDATE `users` SET `agency_id` = `agency_id` WHERE `id` = ?', (int) $host->id),
                    'carried row' => $waits('UPDATE `user_target_earnings` SET `consumed_carried_diamonds` = `consumed_carried_diamonds` WHERE `id` = ?', $rowInA),
                ];
            }
        });

        $this->confirm(1);

        $this->assertSame(['user' => true, 'carried row' => true], $held);
    }

    /** R1 (Youssef): the diamonds A counted with no salary pass before the move are carried: the move prices A first */
    public function test_diamonds_a_counted_with_no_pass_before_the_move_are_carried(): void
    {
        $a = $this->agency();
        $stays = $this->host($a);
        $this->counter($stays, $a, 200000);
        $this->pass($stays);
        $staying = $this->paid($stays);
        $this->assertSame([150.0, 15.0, 7.5], $staying, 'the control: 200k staying put');

        [$a2, $b2] = [$this->agency(), $this->agency()];
        $moved = $this->host($a2);
        $this->counter($moved, $a2, 100000);      // counted in A, no salary pass ran before the move
        $this->move($moved, $b2);
        $this->counter($moved, $b2, 100000);
        $this->pass($moved);

        $this->assertSame($staying, $this->paid($moved), '100k in A never passed, then 100k in B: the 200k tier');
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($moved, $a2), 'A is paid its share of what came down while he was there');
    }

    /** R1b (Youssef): the diamonds A counted after its last pass are carried too */
    public function test_diamonds_a_counted_after_its_last_pass_are_carried(): void
    {
        $a = $this->agency();
        $stays = $this->host($a);
        $this->counter($stays, $a, 100000);
        $this->pass($stays);
        $this->counter($stays, $a, 200000);
        $this->pass($stays);
        $staying = $this->paid($stays);
        $this->assertSame([150.0, 15.0, 7.5], $staying, 'the control: 200k staying put');

        [$a2, $b2] = [$this->agency(), $this->agency()];
        $moved = $this->host($a2);
        $this->counter($moved, $a2, 100000);
        $this->pass($moved);
        $this->counter($moved, $a2, 150000);      // 50k more in A after its last pass
        $this->move($moved, $b2);
        $this->counter($moved, $b2, 50000);
        $this->pass($moved);

        // without A's 50k the window is 150k, the 100k tier: 70 / 7 / 3.5
        $this->assertSame($staying, $this->paid($moved), 'A 150k (50k after its last pass) and B 50k: as 200k staying put');
    }

    /** H02 (Youssef): the agency he is in now is never counted in his carry as well: back in A with nothing new, the 100k tier is paid once */
    public function test_the_current_agency_is_not_carried_on_top_of_its_counter(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);
        $this->move($host, $a);
        $this->pass($host);

        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host), 'A\'s 100k is its counter, not a carry as well (that would make 200k)');
        $row = UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->where('is_finished', 0)->firstOrFail();
        $this->assertEquals(0, (float) $row->carried_diamonds, 'B carried 100k it had from A: nothing of its own');
    }

    /** H16 (Youssef): a carry that moved between the pass's first read and its lock gives the pass up */
    public function test_a_carry_that_moved_during_the_pass_gives_it_up(): void
    {
        [$host, $a, $b] = $this->movedWithACarry();
        $this->counter($host, $b, 50000);
        $service = new HostEarningsService($host->fresh(), month: 9, year: 2026);
        $changed = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$changed, $host, $a) {
            // between the pass's first read of the carry and its lock, the carried row changes (as a late write of A would)
            if (! $changed && str_contains($sql, 'from `users`') && str_contains($sql, 'for update')) {
                $changed = true;
                UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->update(['achieved_diamond' => 200000]);
            }
        });

        $gaveUp = false;
        try {
            $service->calculateTarget(9, 2026);
        } catch (\Modules\AgencyApp\Services\Earnings\DiamondsConsumedDuringEarningPass) {
            $gaveUp = true;
        }

        $this->assertTrue($changed, 'the pass locked the user');
        $this->assertTrue($gaveUp, 'the pass gave up');
    }

    /**
     * Owner 11-16 ("leaving is exactly like a transfer"; it was Youssef's agency_change before): a kick, a leave, a move to no agency close
     * the row as transferred - the agency he leaves keeps what it was paid, his progress goes to the agency he joins next.
     */
    public function test_leaving_closes_the_row_as_transferred(): void
    {
        $membership = app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);
        $leave = [
            'kicked' => fn (User $u) => $membership->kickUserFromAgency($u),
            'left from the app' => fn (User $u) => $membership->kickUserFromAgency($u, 1),
            'moved to no agency (null)' => fn (User $u) => $membership->changeUserAgency($u, null),
            'moved to no agency (0)' => fn (User $u) => $membership->changeUserAgency($u, 0),
        ];
        foreach ($leave as $how => $do) {
            $a = $this->agency();
            $host = $this->host($a);
            $this->counter($host, $a, 100000);
            $this->pass($host);
            $user = $host->fresh();
            DB::transaction(fn () => $do($user));

            $this->assertSame([1, UserTargetEarning::CLOSED_BY_TRANSFERRED], [
                (int) UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('is_finished'),
                UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->value('closed_by'),
            ], $how);
        }
    }

    /** the owner's example 11-16: A reached 100k and paid it, the host left, joined B and reached 200k there: A keeps its 100k, B pays the rest */
    public function test_a_host_who_left_takes_his_progress_to_the_agency_he_joins(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $user = $host->fresh();
        DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 1));
        $this->assertSame(0, (int) $host->fresh()->agency_id, 'he left');
        $this->move($host, $b);
        $this->counter($host, $b, 100000);
        $this->pass($host);

        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host, $a), 'A keeps the 100k tier it was paid');
        $this->assertSame([80.0, 8.0, 4.0], $this->paid($host, $b), 'B pays what came after, from where he stopped');
        $this->assertSame([150.0, 15.0, 7.5], $this->paid($host), 'the 200k tier, once');
    }

    /** a tier not reached before he left is no money of the agency he left: the whole tier is the new agency's */
    public function test_progress_short_of_a_tier_pays_the_agency_he_left_nothing(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 60000);
        $this->pass($host);
        $user = $host->fresh();
        DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 1));
        $this->move($host, $b);
        $this->counter($host, $b, 40000);
        $this->pass($host);

        $this->assertSame([0.0, 0.0, 0.0], $this->paid($host, $a), 'A reached no tier: nothing');
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host, $b), 'B: 60k carried + 40k = the 100k tier');
    }

    /** back in the same agency within the window: the row he left stays closed, a new one reads A's counter again, nothing is paid twice */
    public function test_back_in_the_same_agency_nothing_is_paid_twice(): void
    {
        $a = $this->agency();
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $user = $host->fresh();
        DB::transaction(fn () => app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user));
        $this->move($host, $a);
        $this->counter($host, $a, 200000);
        $this->pass($host);

        $this->assertSame([150.0, 15.0, 7.5], $this->paid($host), 'the 200k tier, once');
        $this->assertSame('transferred', UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $a)->orderBy('id')->value('closed_by'), 'the row he left stays closed');
    }

    /** Youssef (optional): a pass that gives up inside a move rolls the whole move back, nothing half written */
    public function test_a_move_whose_pass_gives_up_writes_nothing(): void
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $locks = 0;
        DB::connection()->beforeExecuting(function (string $sql) use (&$locks, $host, $a) {
            // the owner rule holds the user (HostAgencyRules, agencies 1.7.66), the move locks him, then its pass of A locks him again to
            // write: in between, A's counter is consumed (as a confirm would)
            if (str_contains($sql, 'from `users`') && str_contains($sql, 'for update') && ++$locks === 3) {
                DB::table('monthly_diamond_receives')->where('user_id', $host->id)->where('agency_id', $a)->update(['monthly_diamond_received' => 50000]);
            }
        });

        $gaveUp = false;
        try {
            $this->move($host, $b);
        } catch (\Modules\AgencyApp\Services\Earnings\DiamondsConsumedDuringEarningPass) {
            $gaveUp = true;
        }

        $this->assertTrue($gaveUp, 'the move gave up');
        $this->assertSame($a, (int) $host->fresh()->agency_id, 'still in A');
        $this->assertSame(0, UserTargetEarning::query()->where('user_id', $host->id)->count(), 'no row written, none closed');
        $this->assertEquals(100000, (float) DB::table('monthly_diamond_receives')->where('user_id', $host->id)->where('agency_id', $a)->value('monthly_diamond_received'), 'the counter as it was');
    }

    private const WORKER = 'Modules/AgencyApp/Tests/Support/host_transfer_race_worker.php';

    /** a host moved from A (100k paid) to B with nothing more yet: B's open row reached the 100k tier through the carry */
    private function movedWithACarry(): array
    {
        [$a, $b] = [$this->agency(), $this->agency()];
        $host = $this->host($a);
        $this->counter($host, $a, 100000);
        $this->pass($host);
        $this->move($host, $b);
        $this->pass($host);

        return [$host, $a, $b];
    }

    private function race(array $first, array $second): array
    {
        $round = \Tests\Support\TwoProcessRace::run(base_path(self::WORKER), $first, $second, 1, ['ready' => true, 'timeout' => 90])[0];

        return [trim((string) $round['a']['out']) ?: trim((string) $round['a']['stderr']), trim((string) $round['b']['out']) ?: trim((string) $round['b']['stderr'])];
    }

    /** the window's rows can never consume more carried diamonds than were carried (100k) */
    private function assertConsumedWithinTheCarry(User $host, string $case): void
    {
        $consumed = (float) UserTargetEarning::query()->where('user_id', $host->id)->sum('consumed_carried_diamonds');
        $this->assertLessThanOrEqual(100000.0, $consumed, "{$case}: consumed more carried diamonds than were carried");
    }

    /** 9a: two confirms of the same tier at once: the carry is consumed once */
    public function test_race_two_confirms_consume_the_carry_once(): void
    {
        [$host] = $this->movedWithACarry();

        $answers = $this->race(['confirm', '1'], ['confirm', '1']);

        $this->assertSame(['DONE', 'DONE'], $answers);
        $this->assertConsumedWithinTheCarry($host, 'two confirms');
        $this->assertSame(1, UserTargetEarning::query()->where('user_id', $host->id)->where('closed_by', 'target_consumed')->count(), 'one row consumed');
        $this->assertEquals(100000, (float) UserTargetEarning::query()->where('user_id', $host->id)->sum('consumed_carried_diamonds'));
    }

    /** 9b: a confirm and a move at once: whichever wins, the carry is consumed at most once and the host is paid the tier once */
    public function test_race_a_confirm_and_a_move_never_pay_twice(): void
    {
        [$host, , $b] = $this->movedWithACarry();
        $c = $this->agency();

        $answers = $this->race(['confirm', '1'], ['move', (string) $host->id, (string) $c]);

        $this->assertSame(['DONE', 'DONE'], $answers);
        $this->assertConsumedWithinTheCarry($host, 'a confirm and a move');
        $this->assertSame($c, (int) $host->fresh()->agency_id);
        $this->pass($host);
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host), 'the 100k tier, once, whichever came first');
    }

    /**
     * 9e (the coordinator 11-13): the agency's deletion and a member's salary pass at once, from two connections. The pass holds the user and
     * then writes the BD's line (the BD, then the agency); the deletion takes the users, then the agency. One order for both: no deadlock
     * (1213); the deletion waits for the pass, the host ends in the target agency, and the tier is paid once. Before, the deletion held the
     * agency and waited for the user while the pass held the user and waited for the agency.
     */
    public function test_race_a_deletion_and_a_members_pass_never_deadlock(): void
    {
        $owner = $this->makeUser([]);
        $this->users[] = (int) $owner->id;
        $a = $this->insertAgency(['status' => 1, 'bd_id' => $this->bd(), 'app_owner_id' => $owner->id]);
        $this->agencies[] = $a;
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $a]);
        $target = $this->agency();
        $host = $this->host($a);
        $this->counter($host, $a, 100000);

        // the pass holds the user until the deletion waits for him (seen by the database), the deletion starts once he is held
        $answers = $this->race(
            ['pass', (string) $host->id, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['delete', (string) $a, (string) $target, '--start={barrier}.held', '--me={barrier}.b'],
        );

        foreach ($answers as $answer) {
            $this->assertStringNotContainsString('Deadlock', $answer);
            $this->assertStringNotContainsString('1213', $answer);
        }
        $this->assertSame(['DONE', 'DONE'], $answers);
        $this->assertSame($target, (int) $host->fresh()->agency_id, 'the deletion went through after the pass');
        $this->pass($host);
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host), 'the 100k tier, once');
    }

    /**
     * The agency's settling on its own (AccountForfeiters::run('agency')) and the agency's deletion at once (Mariam's R3b). The deletion holds the
     * agency's people, then its BD, then the agency, and moves the members through the agency's index; the settler holds the agency, then reads its
     * people WITHOUT waiting (agencies 1.7.52): a person the deletion holds is a change, so it refuses at once and lets the agency go, and the deletion
     * goes through. Waiting for the people deadlocked either way round: after the agency (the deletion waits for that agency), and before it (the
     * settler's lock on the agency's index met the deletion's move of its members).
     */
    public function test_race_an_agencys_settling_and_its_deletion_never_deadlock(): void
    {
        $owner = $this->makeUser([]);
        $this->users[] = (int) $owner->id;
        $a = $this->insertAgency(['status' => 1, 'bd_id' => $this->bd(), 'app_owner_id' => $owner->id]);
        $this->agencies[] = $a;
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $a]);
        $target = $this->agency();
        $host = $this->host($a);
        $this->counter($host, $a, 100000);

        $answers = $this->race(
            // the deletion holds its people until the settling has answered: a settling that waited for them never answers, and the race says so
            ['delete', (string) $a, (string) $target, '--hold-at=users', '--held={barrier}.held', '--hold-until={barrier}.done'],
            ['settle', (string) $a, '--start={barrier}.held', '--done={barrier}.done'],
        );

        foreach ($answers as $answer) {
            $this->assertStringNotContainsString('Deadlock', $answer);
            $this->assertStringNotContainsString('1213', $answer);
        }
        $this->assertSame('DONE', $answers[0], 'the deletion went through');
        $this->assertStringStartsWith('EXC App\Support\Account\AccountForfeitRefused ' . __('agencyapp::dashboard.delete_agency_members_changed'), $answers[1], 'the settling refused at once: the deletion holds the people');
        $this->assertNotNull(DB::table('agencies')->where('id', $a)->value('deleted_at'), 'the agency is deleted');
        $this->assertSame($target, (int) $host->fresh()->agency_id);
    }

    /**
     * A BD with an app user and agency A (an owner, a host at 100k not paid yet), another BD, and the target agency under the other BD.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: User} the BD, the other BD, A, the target, the host
     */
    private function aBdAndHisAgency(): array
    {
        $bdUser = $this->makeUser([]);
        $this->users[] = (int) $bdUser->id;
        $bd = $this->bd();
        DB::table('admin_users')->where('id', $bd)->update(['app_id' => (string) $bdUser->id]);
        $this->otherBds[] = $otherBd = (int) DB::table('admin_users')->insertGetId([
            'password' => bcrypt('x'), 'name' => 'QA transfer BD 2', 'type' => 'bd', 'app_id' => null, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = $this->makeUser([]);
        $this->users[] = (int) $owner->id;
        $a = $this->insertAgency(['status' => 1, 'bd_id' => $bd, 'app_owner_id' => $owner->id]);
        $this->agencies[] = $a;
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $a]);
        $target = $this->insertAgency(['status' => 1, 'bd_id' => $otherBd]);
        $this->agencies[] = $target;
        $host = $this->host($a);
        $this->counter($host, $a, 100000);

        return [$bd, $otherBd, $a, $target, $host];
    }

    /** both deletions went through, no deadlock on either side: the agency is gone, the BD is gone, the host is in the target agency */
    private function assertBothDeletionsWentThrough(array $answers, int $bd, int $a, int $target, User $host): void
    {
        foreach ($answers as $answer) {
            $this->assertStringNotContainsString('Deadlock', $answer);
            $this->assertStringNotContainsString('1213', $answer);
        }
        $this->assertSame(['DONE', 'DONE'], $answers);
        $this->assertNotNull(DB::table('agencies')->where('id', $a)->value('deleted_at'), 'the agency is deleted');
        $this->assertNotNull(DB::table('admin_users')->where('id', $bd)->value('deleted_at'), 'the BD is deleted');
        $this->assertSame($target, (int) $host->fresh()->agency_id);
    }

    /**
     * 9f (Adam 11-13, a real deadlock): the agency's deletion and its BD's deletion at once, from two connections, the agency's first. It
     * takes its locks (its people, its BD, the agency, its wallet) and holds them; the BD's deletion starts then and takes his app user, the
     * BD, then his agencies; the agency's deletion goes on once the BD's waits for one of its locks (seen by the database: a race whose sides
     * never meet proves nothing, and a fixed sleep did not make them meet on a busy machine). Before, the agency's deletion held the agency
     * without the BD; the salary pass it runs for the member who moves wrote the BD's line and locked the BD, while the BD's deletion held
     * the BD and waited for the agency: 1213, one of them rolled back. And moving the members through a lock on every user MySQL passes
     * (by the primary key) met the BD's app user, held by the BD's deletion waiting for the BD. Now the BD's deletion waits for the BD.
     */
    public function test_race_an_agencys_deletion_and_its_bds_deletion_never_deadlock(): void
    {
        [$bd, $otherBd, $a, $target, $host] = $this->aBdAndHisAgency();

        $answers = $this->race(
            ['delete', (string) $a, (string) $target, '--hold-at=agency_wallets', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['delete-bd', (string) $bd, (string) $otherBd, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertBothDeletionsWentThrough($answers, $bd, $a, $target, $host);
    }

    /**
     * 9f with no BD picked to take his agencies: A is his only one, and it is gone by the time the BD's deletion holds him. The BD's deletion
     * read his row before it waited (the transaction's snapshot), so a count of his agencies from that snapshot still saw A and refused
     * "pick another BD" (the deletion's own count), or "the BD has 1 agencies" (his settler's). Both count his agencies as they are now.
     */
    public function test_race_an_agencys_deletion_first_leaves_its_bd_with_no_agency_to_move(): void
    {
        [$bd, , $a, $target, $host] = $this->aBdAndHisAgency();

        $answers = $this->race(
            ['delete', (string) $a, (string) $target, '--hold-at=agency_wallets', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['delete-bd', (string) $bd, '0', '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertBothDeletionsWentThrough($answers, $bd, $a, $target, $host);
    }

    /**
     * 9g (Adam 11-13): the same two deletions, the BD's first. It holds his app user and the BD; the agency's deletion starts then and must
     * wait for the BD before it takes the agency; the BD's deletion goes on once it does (seen by the database) and moves his agencies to the
     * other BD. The agency's deletion then finds its BD changed and starts over with the other BD. Taking the BD after the agency, or not
     * at all (the salary pass of the member who moves locks it), held the agency the BD's deletion goes on to: 1213.
     */
    public function test_race_a_bds_deletion_first_and_its_agencys_deletion_never_deadlock(): void
    {
        [$bd, $otherBd, $a, $target, $host] = $this->aBdAndHisAgency();

        $answers = $this->race(
            ['delete-bd', (string) $bd, (string) $otherBd, '--hold-at=admin_users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['delete', (string) $a, (string) $target, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertBothDeletionsWentThrough($answers, $bd, $a, $target, $host);
        $this->assertSame($otherBd, (int) DB::table('agencies')->where('id', $a)->value('bd_id'), 'A went to the other BD before it was deleted');
    }

    /** 9c: two moves at once: one transfer of the open row, the host in one agency, the tier paid once */
    public function test_race_two_moves_never_pay_twice(): void
    {
        [$host, , $b] = $this->movedWithACarry();
        [$c, $d] = [$this->agency(), $this->agency()];

        $answers = $this->race(['move', (string) $host->id, (string) $c], ['move', (string) $host->id, (string) $d]);

        $this->assertSame(['DONE', 'DONE'], $answers);
        $this->assertContains((int) $host->fresh()->agency_id, [$c, $d]);
        $this->assertSame(0, UserTargetEarning::query()->where('user_id', $host->id)->where('user_agency_id', $b)->where('is_finished', 0)->count(), 'B\'s row closed');
        $this->assertConsumedWithinTheCarry($host, 'two moves');
        $this->pass($host);
        $this->assertSame([70.0, 7.0, 3.5], $this->paid($host), 'the 100k tier, once');
    }
}
