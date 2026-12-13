<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\RemainingDiamond;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * `remaining-diamonds` converts a host's unused end-of-month diamonds into
 * coins: it credits users.coin_balance and then writes the remaining_diamonds row that
 * is the ONLY thing stopping the next run from crediting the same host again.
 *
 * Those two writes were not atomic. Anything that throws between them — the
 * insert itself, a lock timeout, a worker kill — leaves the coins paid and no
 * guard row behind, and the command is scheduled monthly and re-runnable by
 * hand, so the next run pays the very same conversion a second time.
 *
 * The guard row was also only re-checked before the credit, never under a
 * lock, so two overlapping runs could both pass the check and both pay.
 *
 * This test injects the failure at exactly that point (an exception while the
 * guard row is being written) and then lets the command run again, which is
 * what the schedule/an operator does. The host must end up with one
 * conversion, not two.
 */
class RemainingDiamondsCreditAtomicityTest extends AgencyRegressionTestCase
{
    private const REMAINING = 1000;
    private const PERCENTAGE = 50;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['remaining_diamonds', 'user_target_earnings', 'settings', 'user_coin_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        $this->setSetting('timezone', 'UTC');
        $this->setSetting('remaining_diamonds_action', '1');
        $this->setSetting('remaining_diamonds', 'coins');
        // the coins are priced by the wallet's user-diamond price since agencies 1.7.76 (wallet.diamond_quote): PERCENTAGE% as the admin sets it
        $this->setSetting('convert_pct_diamond', (string) (self::PERCENTAGE * 100));
    }

    private ?array $savedCalls = null;

    protected function tearDown(): void
    {
        if ($this->savedCalls !== null) {
            (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        }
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

    private function makeHostWithLastMonthRemainder(int $agencyId): User
    {
        $host = $this->makeUser(['agency_id' => $agencyId, 'type_user' => 1, 'coin_balance' => 0]);
        $previous = Carbon::now()->subMonth();

        UserTargetEarning::create([
            'user_id' => $host->id,
            'user_agency_id' => $agencyId,
            'month' => $previous->month,
            'year' => $previous->year,
            'is_finished' => 0,
            'earning_usd' => 0,
            'agency_earning_usd' => 0,
            'remaining_diamond' => self::REMAINING,
        ]);

        return $host;
    }

    public function test_a_failure_between_the_credit_and_its_guard_row_does_not_pay_the_conversion_twice(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeHostWithLastMonthRemainder($agencyId);
        $expected = (int) floor((self::PERCENTAGE / 100) * self::REMAINING);

        // Fail exactly where the pair is torn: the coins have been credited,
        // the guard row is going in. Scoped to this host so unrelated rows in
        // the shared QA schema cannot swallow the injected failure.
        $failing = true;
        RemainingDiamond::creating(function (RemainingDiamond $row) use (&$failing, $host) {
            if ($failing && (int) $row->user_id === (int) $host->id) {
                throw new RuntimeException('QA: simulated crash between the coin credit and its guard row');
            }
        });

        Artisan::call('remaining-diamonds');

        $this->assertSame(
            0,
            RemainingDiamond::where('user_id', $host->id)->count(),
            'Fixture sanity: the guard row must not exist after the injected failure.'
        );
        $this->assertSame(
            0,
            (int) User::find($host->id)->coin_balance,
            'The credit must roll back with the guard row it belongs to; coins paid without a guard row are paid again next run.'
        );

        // The next scheduled run (or an operator re-running it by hand).
        $failing = false;
        Artisan::call('remaining-diamonds');

        $this->assertSame($expected, (int) User::find($host->id)->coin_balance, 'The conversion must be paid exactly once.');
        $this->assertSame(1, RemainingDiamond::where('user_id', $host->id)->count(), 'Exactly one guard row per conversion.');
        $this->assertSame(
            1,
            DB::table('user_coin_logs')->where('user_id', $host->id)->where('type', 'remaining_diamonds')->count(),
            'The coin log must record the conversion once; a rolled-back credit must not leave a log row behind.'
        );
    }

    /**
     * The 'diamonds' setting carries the remainder into this month instead of
     * paying coins, and it writes BOTH views of "diamonds received this month":
     * the monthly_diamond_receives counter and a gift_logs row. That pairing is
     * deliberate — the manual recompute tool that rebuilt the counter from
     * SUM(gift_logs.giftPrice) was removed 2026-09-02, but DiamondReadService
     * still treats gift_logs as the live source of truth, so the two views must
     * agree — and it is the one legitimate
     * (giftId=0, roomowner_id=0, sender_id=0) row, which both
     * diamonds:purge-synthetic-rows and diamonds:shadow-compare recognise by
     * its correlated remaining_diamonds entry.
     *
     * So this guard pins two things at once: the carry-forward lands in each
     * view exactly once across a re-run, and the correlation those two
     * classifiers depend on holds (same user, same amount, same instant).
     */
    public function test_diamond_carry_forward_reaches_both_views_exactly_once(): void
    {
        $this->setSetting('remaining_diamonds', 'diamonds');

        $agencyId = $this->insertAgency();
        $host = $this->makeHostWithLastMonthRemainder($agencyId);
        $now = Carbon::now();

        Artisan::call('remaining-diamonds');
        Artisan::call('remaining-diamonds');

        $counter = (int) DB::table('monthly_diamond_receives')
            ->where('user_id', $host->id)
            ->where('agency_id', $agencyId)
            ->where('month', $now->month)
            ->where('year', $now->year)
            ->value('monthly_diamond_received');

        $this->assertSame(self::REMAINING, $counter, 'The remainder must be carried into the monthly counter once.');

        $carryRows = DB::table('gift_logs')
            ->where('receiver_id', $host->id)
            ->where('giftId', 0)
            ->where('roomowner_id', 0)
            ->where('sender_id', 0)
            ->get(['giftPrice']);

        $this->assertCount(1, $carryRows, 'The carry-forward must appear once in gift_logs, the live source of truth for received diamonds.');
        $this->assertSame((float) self::REMAINING, (float) $carryRows[0]->giftPrice);

        $guards = RemainingDiamond::where('user_id', $host->id)->where('type', 'diamonds')->get();
        $this->assertCount(1, $guards);
        $this->assertSame(
            (float) $carryRows[0]->giftPrice,
            (float) $guards[0]->amount,
            'diamonds:purge-synthetic-rows and diamonds:shadow-compare tell this legitimate row apart from the ProcessTargetDiamonds artifact by exactly this amount correlation — it must hold.'
        );
    }

    public function test_a_second_run_after_a_successful_one_pays_nothing_more(): void
    {
        $agencyId = $this->insertAgency();
        $host = $this->makeHostWithLastMonthRemainder($agencyId);
        $expected = (int) floor((self::PERCENTAGE / 100) * self::REMAINING);

        Artisan::call('remaining-diamonds');
        $this->assertSame($expected, (int) User::find($host->id)->coin_balance);

        Artisan::call('remaining-diamonds');

        $this->assertSame($expected, (int) User::find($host->id)->coin_balance, 'The existing guard row must keep the second run from paying again.');
        $this->assertSame(1, RemainingDiamond::where('user_id', $host->id)->count());
    }
}
