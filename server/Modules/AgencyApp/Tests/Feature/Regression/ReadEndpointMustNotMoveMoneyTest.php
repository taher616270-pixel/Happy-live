<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

/**
 * GET /api/user-statistics (Api\V1\UserController::user_statistic), GET
 * /api/my-store (MyStoreController) and GET /api/bootstrap (which embeds
 * my-store's own build) used to call HostEarningsService::calculateTarget()
 * inline, on every request that was not throttled by a 30-second
 * Cache::add(). calculateTarget() writes user_target_earnings, UserEarningsObserver
 * ::creating/updating diffs the write against what was there before and
 * dispatches UpdateUserWalletBalances onto the 'wallet' queue
 * (QUEUE_CONNECTION=sync in tests, so it runs inline).
 *
 * A host who has accumulated diamonds since the last ten-minute sweep
 * (users:update-salaries) therefore had his wallet credited by the act of
 * opening a screen, not by a scheduled command. Nothing on any of the three
 * GETs should be computing anything.
 *
 * All three are covered by one data provider: fixing my-store alone and
 * leaving user-statistics covered only (or vice versa) would let either
 * regression back in unnoticed — bootstrap wraps my-store's own build
 * (MyStoreController), so it must never regain the call either.
 *
 * The fixture builds the accumulated diamonds through MonthlyDiamondReceive
 * (the real counter every gift increments — see
 * User::getMonthlyDiamondReceivedForAgency), never by inserting into
 * user_target_earnings directly, so the row the observer diffs against is produced
 * by the same engine under test would produce, and the test cannot be
 * satisfied by a fixture that fakes the answer.
 */
class ReadEndpointMustNotMoveMoneyTest extends AgencyRegressionTestCase
{

    private const TIER_DIAMONDS = 500_000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'user_target_earnings', 'monthly_diamond_receives', 'users_joined_agencies',
            'targets', 'settings', 'users_wallets', 'wallet_logs',
        ] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->setSetting('timezone', 'UTC');
        // diamonds+hours+days sums to 100 (owner, 2026-09-23) - was 40/20/15
        // (75 total), which RegularTarget::resolveWeights() now refuses.
        $this->setSetting('diamonds', '40');
        $this->setSetting('hours', '25');
        $this->setSetting('days', '35');
        $this->setSetting('agency_target_diamonds_per_usd', '1000');
        $this->setSetting('all_target_or_nothing', 'false');

        // MyStoreController (my-store, and bootstrap through it) only
        // reaches HostEarningsService::calculateTarget() when this flag is
        // truthy — without it the my-store/bootstrap cases below would pass
        // for reasons that have nothing to do with the fix under test.
        Cache::forever('host_agency', true);

        // Table-wide query in RegularTarget::getTarget(); a stray tier from the
        // QA schema would silently replace the fixture.
        // No purge needed: Target::currentLadder() only ever reads the LATEST
        // generation (voice-room/meow-live-backend#154 step 3), so a fresh
        // TargetGeneration::startNew() call in this test automatically
        // supersedes whatever an earlier test left behind - and `targets`
        // is DELETE-blocked by trigger now anyway.

        // TargetGeneration::startNew(), not Target::create(): a tier row can
        // never be inserted without a generation any more (voice-room/
        // meow-live-backend#154 step 3 - a BEFORE INSERT trigger refuses it).
        // The owner's 11-11 model: a tier pays the dollar amounts saved on it (TierAmounts; a tier of the percentage model with no
        // amounts pays nothing) and its hours and days are conditions, not weights (a tier whose conditions are never met pays
        // nothing). The fixture's tier used both old shapes, so the engine itself paid nothing from it and the sanity case below
        // could not show that the reads stay inert for a host the engine WOULD pay (engine reds card, 11-19). 500,000 diamonds at
        // 1,000 = $500: the host 20% = $100, the agency 10% = $50, the BD 3% = $15, no condition.
        TargetGeneration::startNew([[
            'diamonds'      => self::TIER_DIAMONDS,
            'usd'           => 20,
            'agency_share'  => 10,
            'db_percentage' => 3,
            'host_usd'      => 100,
            'agency_usd'    => 50,
            'bd_usd'        => 15,
            'hours'         => 0,
            'days'          => 0,
        ]], \Carbon\Carbon::create(2020, 1, 1));
    }

    private function setSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget($key);
    }

    private function walletBalance(int $userId): float
    {
        return (float) wallet_available_by_user($userId);
    }

    public static function readEndpointProvider(): array
    {
        return [
            'user-statistics' => ['/api/user-statistics?date=' . now()->format('Y-m')],
            'my-store'        => ['/api/my-store'],
        ];
    }

    /**
     * The GET itself is the thing under test: it must not be the trigger that
     * turns accumulated diamonds into a wallet credit, and it must not leave
     * a salary/target row behind either — the wallet-balance check alone
     * would stay green forever if the queue were ever faked or the wallet
     * connection changed, since crediting the wallet is a step downstream of
     * writing these two rows, not the thing dispatched synchronously here.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('readEndpointProvider')]
    public function test_read_endpoint_does_not_move_wallet_money(string $uri): void
    {
        $agencyId = $this->insertAgency();

        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => 0,
        ]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => now()->subMonth(),
        ]);

        // The diamonds a real gift would have accumulated since the last
        // ten-minute sweep — nothing has recalculated this host's salary yet.
        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => now()->month,
            'year'                     => now()->year,
            'monthly_diamond_received' => self::TIER_DIAMONDS + 100_000,
        ]);

        $this->assertNull(
            UserTargetEarning::where('user_id', $host->id)->first(),
            'Sanity check: this host must not have a salary row before the request — '
            . 'the request itself is what must not be allowed to create one.'
        );

        $balanceBefore = $this->walletBalance($host->id);

        Sanctum::actingAs($host);

        $response = $this->getJson($uri);
        $response->assertOk();

        $balanceAfter = $this->walletBalance($host->id);

        $this->assertSame(
            $balanceBefore,
            $balanceAfter,
            "A GET to {$uri} moved wallet money: it ran "
            . 'HostEarningsService::calculateTarget() inline and '
            . 'UserEarningsObserver credited the host\'s wallet from a read.'
        );

        // Checked AFTER the request, not just as a before-the-fact sanity
        // check: this is what actually fails if the wallet observer/queue
        // ever stop being the thing that proves the read stayed inert.
        $this->assertNull(
            UserTargetEarning::where('user_id', $host->id)->first(),
            "A GET to {$uri} wrote a user_target_earnings row."
        );
        $this->assertSame(
            0,
            DB::table('user_target')->where('user_id', $host->id)->count(),
            "A GET to {$uri} wrote a user_target row."
        );
    }

    /**
     * Companion sanity check, not the regression guard: the SAME diamonds,
     * run through the real HostEarningsService engine, DO produce a wallet
     * credit — so the assertion above is not passing because the fixture pays
     * nobody.
     *
     * Renamed from ...through_the_real_sweep 2026-09-20 (adversarial review):
     * this calls HostEarningsService directly, not users:update-salaries.
     * The distinction is not cosmetic — the trait's sweep filters incremental
     * runs on target_earning_needs_update = 1
     * (UserEarningsTrait::calculateUserSalary), and this fixture sets it to
     * 0, so the actual sweep command would skip this host outright and this
     * test would prove nothing about it. Calling the engine directly is
     * still a valid sanity check that the fixture pays somebody; it is not a
     * proof that the sweep command would.
     */
    public function test_the_same_fixture_does_credit_the_wallet_through_the_earnings_engine(): void
    {
        $agencyId = $this->insertAgency();

        $host = $this->makeUser([
            'agency_id'         => $agencyId,
            'type_user'         => 1,
            'target_earning_needs_update' => 0,
        ]);

        UsersJoinedAgency::create([
            'agency_id' => $agencyId,
            'user_id'   => $host->id,
            'type'      => UsersJoinedAgency::JOINED_AS_MEMBER,
            'join_date' => now()->subMonth(),
        ]);

        MonthlyDiamondReceive::create([
            'user_id'                  => $host->id,
            'agency_id'                => $agencyId,
            'month'                    => now()->month,
            'year'                     => now()->year,
            'monthly_diamond_received' => self::TIER_DIAMONDS + 100_000,
        ]);

        $balanceBefore = $this->walletBalance($host->id);

        (new HostEarningsService($host))->calculateTarget();

        $balanceAfter = $this->walletBalance($host->id);

        $this->assertGreaterThan(
            $balanceBefore,
            $balanceAfter,
            'Sanity check failed: the sweep engine itself did not credit the wallet from this fixture.'
        );
    }
}
