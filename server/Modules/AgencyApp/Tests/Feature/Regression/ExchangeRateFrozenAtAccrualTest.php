<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unified earnings engine, step 2 (voice-room/meow-live-backend, 2026-09-21).
 *
 * \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd() used to be read LIVE on every salary pass
 * (Common.php, then Modules/AgencyApp/Services/Earnings/HostEarningsService.php calling
 * \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetUsd()). A window's row is recomputed on every sweep while
 * it stays open, and that recompute reprices the tier's WHOLE diamond value
 * — not the increment — at whatever the exchange rate is at the moment the
 * pass runs. An admin changing agency_target_diamonds_per_usd between two
 * passes of the same still-open window therefore applied the new rate
 * retroactively to diamonds the host had already banked under the old one:
 * the exact shape of incident #6.
 *
 * The fix freezes the rate (and the diamonds/hours/days split) into the
 * user_target_earnings row the first time the window is written, and every later
 * pass of THAT SAME window reprices at the frozen value instead of the live
 * one (HostEarningsService::resolveRateAndWeights).
 */
// 2026-11-11 (owner's dollars model): a tier pays absolute amounts, so a row without a rate snapshot is not priced "at the live
// rate" any more; that case was removed (Karam's review). The no-repricing case after a paid window stays.
class ExchangeRateFrozenAtAccrualTest extends AgencyRegressionTestCase
{

    private int $month;
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['targets', 'user_target_earnings', 'user_target', 'monthly_diamond_receives', 'settings'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in meow_qa_test.");
            }
        }

        $this->setSetting('timezone', 'UTC');
        $this->setSetting('diamonds', '100');
        $this->setSetting('hours', '0');
        $this->setSetting('days', '0');
        $this->setSetting('all_target_or_nothing', 'false');
        $this->setRate(1000);

        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        $now         = Carbon::now('UTC');
        $this->month = (int) $now->month;
        $this->year  = (int) $now->year;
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

    private function setRate(int $diamondsPerUsd): void
    {
        $this->setSetting('agency_target_diamonds_per_usd', (string) $diamondsPerUsd);
    }

    private function periodStart(): Carbon
    {
        return Carbon::create($this->year, $this->month, 1, 0, 0, 0, 'UTC');
    }

    private function seedHost(int $agencyId, int $diamonds): User
    {
        $host = $this->makeUser([
            'agency_id'    => $agencyId,
            'type_user'    => 1,
            'monthly_days' => 0,
        ]);

        DB::table('users_joined_agencies')->insert([
            'agency_id'  => $agencyId,
            'user_id'    => $host->id,
            'type'       => 1,
            'join_date'  => $this->periodStart(),
            'created_at' => $this->periodStart(),
            'updated_at' => $this->periodStart(),
        ]);

        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => $this->month,
            'year'                     => $this->year,
            'monthly_diamond_received' => $diamonds,
        ]);

        return $host->fresh();
    }

    private function runEngine(User $host): void
    {
        (new HostEarningsService($host, month: $this->month, year: $this->year))
            ->calculateTarget($this->month, $this->year);
    }

    private function salaryRow(User $host, int $agencyId): ?object
    {
        return DB::table('user_target_earnings')
            ->where('user_id', $host->id)
            ->where('user_agency_id', $agencyId)
            ->where('month', $this->month)->where('year', $this->year)
            ->first();
    }

    public function test_a_rate_change_after_the_window_already_paid_does_not_reprice_it(): void
    {
        $agencyId = $this->insertAgency();
        // hours/days weights are 0, so achieving nothing on them still pays
        // the full diamonds share (100%) — no live-time fixture needed.
        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        TargetGeneration::startNew([[
            'diamonds'              => 100000,
            'usd'                   => 20,
            'agency_share'          => 10,
            'db_percentage'         => 3,
            'hours'                 => 0,
            'days'                  => 0,
        ]], Carbon::create(2020, 1, 1));

        $host = $this->seedHost($agencyId, 100000);

        // Pass 1: rate = 1000 diamonds/$. 100000 / 1000 = 100.00 tier value,
        // 20% of it = 20.00, achievedShare = 1.0 (diamonds weight alone is 100).
        $this->runEngine($host);

        $afterFirstPass = $this->salaryRow($host, $agencyId);
        $this->assertNotNull($afterFirstPass, 'the engine must write a user_target_earnings row.');
        $this->assertSame('20.0000', (string) $afterFirstPass->earning_usd, 'earning_usd after the first pass');

        // The host has banked nothing new. An admin now DOUBLES the exchange
        // rate — the diamonds-per-dollar conversion halves the dollar value of
        // the SAME 100000 diamonds the row above already paid for.
        $this->setRate(2000);

        // \Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService::getTargetDiamondsPerUsd() memoises the resolved rate on a
        // SCOPED container binding for "one request/job" (its own docblock) —
        // production gets a fresh one per request via Octane's
        // FlushTemporaryContainerInstances. A single PHPUnit process is one
        // long-lived container, so without this the second pass below would
        // silently keep seeing pass 1's rate regardless of whether the freeze
        // fix is present, and this test would pass for the wrong reason on
        // BOTH sides of the fix. This line is what makes pass 2 a genuine
        // second request as far as that memoisation is concerned.
        app()->forgetScopedInstances();

        // Pass 2: same window, same host, same diamonds — only the setting the
        // sweep reads changed in between. Nothing about this host's own
        // activity justifies a different number.
        $this->runEngine($host);

        $afterSecondPass = $this->salaryRow($host, $agencyId);

        $this->assertSame(
            '20.0000',
            (string) $afterSecondPass->earning_usd,
            'a rate change after this window had already paid 20.0000 must not reprice it — '
            . 'it must stay frozen at the rate the row was first written under (1000 diamonds/$), '
            . 'not fall to 10.0000 under the new live rate (2000 diamonds/$). This is incident #6.'
        );
    }

}
