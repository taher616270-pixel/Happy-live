<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Models\User;
use App\Support\FeatureCalls;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W6 U1 / #1270: the answers the agencies feature gives to the user core through FeatureCalls ('agency.is_app_owner',
 * 'earnings.user_static') come from the REAL AgencyAppServiceProvider (no flush, no fake) over real rows, and match what
 * UserService::changeAgency / userStatic answered before the move (AgencyRepository::getAgencyByOwnerId on app_owner_id behind the
 * host-agency scope; UserEarningsRepository + TargetRepository::getByDiamonds).
 */
class AgencyAppFeatureCallsRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private const NOT_REGISTERED = 'NOT-REGISTERED';

    private function agency(int $type, ?int $appOwnerId, int $panelOwnerId): int
    {
        return DB::table('agencies')->insertGetId([
            'type' => $type, 'owner_id' => $panelOwnerId, 'app_owner_id' => $appOwnerId,
            'name' => 'W6-Agency-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function earning(int $userId, int $month, int $year, array $over = []): void
    {
        DB::table('user_target_earnings')->insert(array_merge([
            'user_id' => $userId, 'month' => $month, 'year' => $year, 'user_agency_id' => random_int(1, 1_000_000),
            'hours' => '0/0', 'days' => '0/0', 'earning_usd' => 0, 'cut_amount' => 0, 'diamond' => '0 / 0',
            'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    /** Past generations of tiers are locked against deletes, so the tests use diamond figures far above any real tier (BASE + n). */
    private const BASE = 800_000_000;

    private function targets(array $offsets): void
    {
        \Modules\AgencyApp\Entities\TargetGeneration::startNew(array_map(fn ($o) => ['diamonds' => self::BASE + $o], $offsets), now());
    }

    // ---------------------------------------------------------------- agency.is_app_owner

    public function test_the_app_owner_of_a_host_agency_is_an_owner_and_the_panel_owner_is_not(): void
    {
        $appOwner = User::factory()->create();
        $panelOwner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->agency(1, $appOwner->id, $panelOwner->id);

        $this->assertNotNull(\App\Support\UserPayload::value(null, 'account_delete_blocker', $appOwner->id, self::NOT_REGISTERED), 'the agencies feature answers, true for the app owner');
        $this->assertNull(\App\Support\UserPayload::value(null, 'account_delete_blocker', $panelOwner->id, self::NOT_REGISTERED), 'owner_id is the panel account, a different account');
        $this->assertNull(\App\Support\UserPayload::value(null, 'account_delete_blocker', $stranger->id, self::NOT_REGISTERED));
    }

    public function test_an_owner_of_a_shipping_agency_only_is_not_blocked_as_before(): void
    {
        $shippingOwner = User::factory()->create();
        $this->agency(2, $shippingOwner->id, 0);

        $this->assertNull(\App\Support\UserPayload::value(null, 'account_delete_blocker', $shippingOwner->id, self::NOT_REGISTERED), 'the host-agency scope hides the shipping agency, as it did for getAgencyByOwnerId');
    }

    // ---------------------------------------------------------------- earnings.user_static

    public function test_user_static_sums_up_to_the_month_reads_the_latest_row_and_points_at_the_next_target(): void
    {
        $user = User::factory()->create();
        $this->targets([2000, 3000]);
        // an earlier month counts in the salary total (<= month), the later month does not
        $this->earning($user->id, 2, 2026, ['earning_usd' => 20, 'cut_amount' => 0]);
        $this->earning($user->id, 4, 2026, ['user_agency_id' => 1, 'earning_usd' => 50, 'cut_amount' => 10, 'hours' => '1/1', 'days' => '1/1', 'diamond' => '10 / 10']);
        $this->earning($user->id, 4, 2026, ['user_agency_id' => 2, 'earning_usd' => 5, 'cut_amount' => 0, 'hours' => '5/10', 'days' => '3/20', 'diamond' => (self::BASE + 1000) . ' / 5000']);
        $this->earning($user->id, 5, 2026, ['earning_usd' => 999, 'cut_amount' => 0]);

        $out = \App\Support\UserPayload::value(null, 'host_earnings', $user, self::NOT_REGISTERED, ['month' => 4, 'year' => 2026]);

        $this->assertIsArray($out, 'the agencies feature answers');
        $this->assertEquals(20 + (50 - 10) + 5, $out['total_usd']);
        $this->assertSame('5/10', $out['current_total_hour'], 'the latest row of the month');
        $this->assertSame('3/20', $out['current_total_day']);
        $this->assertSame((self::BASE + 1000) . ' / ' . (self::BASE + 2000), $out['diamond'], 'the figure is shown against the next target above it');
    }

    public function test_user_static_through_the_user_service_matches_the_old_shape(): void
    {
        $user = User::factory()->create();
        $this->targets([2000]);
        $this->earning($user->id, 4, 2026, ['earning_usd' => 12.9, 'hours' => '5/10', 'days' => '3/20', 'diamond' => (self::BASE + 1000) . ' / 5000']);

        $out = app(\Modules\AgencyApp\Http\Controllers\Api\UserStatisticController::class)->userStatic($user, 4, 2026);

        $this->assertSame(['total_diamond', 'total_usd', 'current_total_hour', 'current_total_day', 'diamond'], array_keys($out));
        $this->assertEquals(12, $out['total_usd'], 'floored, as before');
        $this->assertSame('5/10', $out['current_total_hour']);
        $this->assertSame('3/20', $out['current_total_day']);
        $this->assertSame((self::BASE + 1000) . ' / ' . (self::BASE + 2000), $out['diamond']);
    }

    public function test_user_static_of_a_host_with_no_row_is_zeros(): void
    {
        $user = User::factory()->create();
        $this->targets([2000]);
        $this->earning($user->id, 3, 2026, ['earning_usd' => 70]); // another month: no row for 4/2026

        $out = \App\Support\UserPayload::value(null, 'host_earnings', $user, self::NOT_REGISTERED, ['month' => 4, 'year' => 2026]);

        $this->assertSame(['total_usd' => 0, 'current_total_hour' => '0 / 0', 'current_total_day' => '0 / 0', 'diamond' => '0 / 0'], $out, 'no row this month: nothing is shown, not the earlier months total');
    }

    public function test_a_null_diamond_stays_zero_and_a_figure_above_every_target_stays_as_written(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->targets([2000]);
        $this->earning($user->id, 4, 2026, ['diamond' => null]);
        $this->earning($other->id, 4, 2026, ['diamond' => '9000000000000 / 5000']);

        $this->assertSame('0 / 0', \App\Support\UserPayload::value(null, 'host_earnings', $user, self::NOT_REGISTERED, ['month' => 4, 'year' => 2026])['diamond']);
        $this->assertSame('9000000000000 / 5000', \App\Support\UserPayload::value(null, 'host_earnings', $other, self::NOT_REGISTERED, ['month' => 4, 'year' => 2026])['diamond'], 'no next target: the stored text');
    }

    public function test_user_statistics_use_the_earnings_the_agencies_give(): void
    {
        $user = User::factory()->create();
        $user->total_diamond_received = 900;

        \App\Support\UserPayload::flush();
        $this->assertSame(
            ['total_diamond' => 900, 'total_usd' => 0.0, 'current_total_hour' => '0 / 0', 'current_total_day' => '0 / 0', 'diamond' => '0 / 0'],
            app(\Modules\AgencyApp\Http\Controllers\Api\UserStatisticController::class)->userStatic($user, 10, 2026),
            'without the earnings feature: zeros'
        );

        $args = null;
        \App\Support\UserPayload::register('host_earnings', 'agencies', function ($u, $resource, array $ctx) use (&$args) {
            $args = [$u->id, $ctx['month'], $ctx['year']];

            return ['total_usd' => 12.9, 'current_total_hour' => '5 / 10', 'current_total_day' => '2 / 4', 'diamond' => '100 / 300'];
        });
        $stats = app(\Modules\AgencyApp\Http\Controllers\Api\UserStatisticController::class)->userStatic($user, 10, 2026);

        $this->assertSame([$user->id, 10, 2026], $args);
        $this->assertSame(['total_diamond' => 900, 'total_usd' => 12.0, 'current_total_hour' => '5 / 10', 'current_total_day' => '2 / 4', 'diamond' => '100 / 300'], $stats);
    }
}
