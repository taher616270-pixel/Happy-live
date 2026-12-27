<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;

/**
 * ProcessTargetDiamonds closes a completed salary row and carries the surplus
 * above the completed tier forward as the host's new monthly running total.
 * It wrote that counter only when the surplus was strictly positive, so the
 * EXACT hit (monthly total == target diamonds, surplus 0) left the counter
 * standing at the full amount that had just been paid for.
 *
 * The next HostEarningsService pass reads that same counter
 * (User::getMonthlyDiamondReceivedForAgency), re-matches the SAME tier
 * (RegularTarget::getTarget returns the highest tier with diamonds <= total),
 * finds no unfinished salary row (this job just closed it) and CREATES a new
 * one — and UserEarningsObserver::creating diffs a fresh row against
 * oldData = 0, so WalletHelper credits the entire salary a second time.
 *
 * The tier must therefore be consumed from the counter whenever it is
 * achieved, surplus or not. Nothing about the amounts changes: a positive
 * surplus is still carried forward exactly as before, and a counter below the
 * target is still left untouched.
 */
class TargetExactHitDoubleSalaryTest extends AgencyRegressionTestCase
{
    private const TARGET_DIAMONDS = 400000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'user_target_earnings', 'monthly_diamond_receives', 'user_target', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        if (!Schema::hasColumn('monthly_diamond_receives', 'agency_id')) {
            $this->markTestSkipped('monthly_diamond_receives.agency_id column missing — run the 2026_08_31 migration first.');
        }

        $this->setSetting('timezone', 'UTC');
        // 100% of the tier is payable; 1000 diamonds = 1 USD of tier value.
        // hours/days pinned to 0 so the three sum to exactly 100
        // (RegularTarget::resolveWeights() now refuses any other total,
        // owner 2026-09-23) - previously left unset and implicitly 0 only by
        // accident of whatever the schema happened to default to.
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget($key);
    }

    private function makeTier(int $diamonds): Target
    {
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        $generation = TargetGeneration::startNew([[
            'diamonds' => $diamonds,
            'usd' => 10,
            'agency_share' => 10,
            'app_profit_percentage' => 5,
            'db_percentage' => 5,
            'hours' => 0,
            'days' => 0,
            'moment' => '0,0,0',
            'reel' => '0,0,0',
        ]], \Carbon\Carbon::create(2020, 1, 1));

        return Target::where('generation_id', $generation->id)->firstOrFail();
    }

    private function setCounter(User $host, int $agencyId, int $amount): void
    {
        $now = Carbon::now();

        MonthlyDiamondReceive::updateOrCreate(
            [
                'user_id' => $host->id,
                'agency_id' => $agencyId,
                'month' => $now->month,
                'year' => $now->year,
            ],
            ['monthly_diamond_received' => $amount]
        );
    }

    private function counter(User $host, int $agencyId): int
    {
        $now = Carbon::now();

        return (int) MonthlyDiamondReceive::where('user_id', $host->id)
            ->where('agency_id', $agencyId)
            ->where('month', $now->month)
            ->where('year', $now->year)
            ->value('monthly_diamond_received');
    }

    private function walletBalance(User $host): string
    {
        return (string) (DB::table('users_wallets')->where('user_id', $host->id)->value('balance') ?? '0.00');
    }

    private function openSalaryRow(User $host, int $agencyId, Target $target): UserTargetEarning
    {
        $now = Carbon::now();

        return UserTargetEarning::create([
            'user_id' => $host->id,
            'user_agency_id' => $agencyId,
            'target_id' => $target->id,
            'month' => $now->month,
            'year' => $now->year,
            'is_finished' => 0,
        ]);
    }

    public function test_exact_target_hit_consumes_the_tier_from_the_monthly_counter(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        $target = $this->makeTier(self::TARGET_DIAMONDS);

        $this->setCounter($host, $agencyId, self::TARGET_DIAMONDS);
        $this->openSalaryRow($host, $agencyId, $target);

        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(
            0,
            $this->counter($host, $agencyId),
            'An exactly-achieved tier must be consumed from the monthly counter; leaving it standing re-awards the same tier next pass.'
        );

        // Replay: the job is idempotent through is_finished, so a second run
        // must not subtract the tier a second time either.
        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(0, $this->counter($host, $agencyId), 'A replay must not touch the counter again.');
    }

    public function test_surplus_above_the_tier_is_still_carried_forward_unchanged(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        $target = $this->makeTier(self::TARGET_DIAMONDS);

        $this->setCounter($host, $agencyId, self::TARGET_DIAMONDS + 120000);
        $this->openSalaryRow($host, $agencyId, $target);

        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(120000, $this->counter($host, $agencyId), 'Surplus carry-forward must keep behaving exactly as before.');
    }

    public function test_counter_below_the_tier_is_left_untouched(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        $target = $this->makeTier(self::TARGET_DIAMONDS);

        $this->setCounter($host, $agencyId, 150000);
        $this->openSalaryRow($host, $agencyId, $target);

        (new ProcessTargetDiamonds($target))->handle();

        $this->assertSame(
            150000,
            $this->counter($host, $agencyId),
            'A host who has not reached the tier must keep every diamond of progress.'
        );
    }

    /**
     * End to end, through the real salary path: HostEarningsService awards the
     * tier, ProcessTargetDiamonds closes it, HostEarningsService runs again.
     * The wallet must hold one salary, not two.
     */
    public function test_exact_target_hit_is_not_paid_a_second_time_by_the_next_salary_pass(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1]);
        $target = $this->makeTier(self::TARGET_DIAMONDS);

        $this->setCounter($host, $agencyId, self::TARGET_DIAMONDS);

        (new HostEarningsService($host->fresh()))->calculateTarget();

        $salary = UserTargetEarning::where('user_id', $host->id)->where('is_finished', 0)->firstOrFail();
        $this->assertTrue((float) $salary->earning_usd > 0, 'Fixture sanity: the achieved tier must pay something.');

        $paidOnce = $this->walletBalance($host);
        $this->assertTrue((float) $paidOnce > 0, 'Fixture sanity: the first award must reach the wallet.');

        (new ProcessTargetDiamonds($target))->handle();

        // The admin confirms targets again / the scheduler recalculates: the
        // host has earned nothing new since, so nothing new may be paid.
        (new HostEarningsService($host->fresh()))->calculateTarget();

        $this->assertSame(
            $paidOnce,
            $this->walletBalance($host),
            'The same tier was paid twice: the counter still read as achieved, so a second UserTargetEarning row was created and credited in full.'
        );

        $this->assertSame(
            1,
            UserTargetEarning::where('user_id', $host->id)->where('target_id', $target->id)->count(),
            'Only one salary row may exist for one achievement of one tier.'
        );
    }
}
