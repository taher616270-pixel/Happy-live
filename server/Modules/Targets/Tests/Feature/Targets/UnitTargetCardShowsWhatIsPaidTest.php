<?php

namespace Modules\Targets\Tests\Feature\Targets;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService;
use Modules\Targets\Services\Earnings\UnitTargetStats;
use Tests\TestCase;

/**
 * The units card of the host shows, for one unit, what the unit system pays him: the host amount stored on the version in force
 * (UnitTargetSalaryRows::perUnitAmounts), and nothing for a version without amounts, which pays nothing. It showed a price worked out
 * from the coin price of today, so after the coin price changed the card said one amount and the wallet received another.
 */
class UnitTargetCardShowsWhatIsPaidTest extends TestCase
{
    use DatabaseTransactions;

    private Carbon $at;

    protected function setUp(): void
    {
        parent::setUp();
        // later than any version another test leaves, so the one written here is the version in force
        $this->at = Carbon::create(2099, 6, 15, 12);
    }

    public function test_the_card_shows_the_stored_host_amount_after_the_coin_price_changed(): void
    {
        // saved when 1000 coins made $1: 1000 diamonds a unit, 70% for the host, so $0.70
        $this->version(['unit_diamonds' => 1000, 'unit_amount' => '0.7000', 'host_percent' => '70.00', 'agency_amount' => '0.1000', 'bd_amount' => '0.0500', 'coin_rate' => 1000]);
        // the coin price is 2000 coins for $1 now: the same version still pays $0.70
        $this->coinPrice('2000');

        $card = app(UnitTargetStats::class)->forHost(User::factory()->create(), $this->at);

        $this->assertSame('0.7000', $card['host_amount_per_unit']);
    }

    public function test_a_version_without_amounts_shows_nothing_for_a_unit_as_it_pays_nothing(): void
    {
        $this->version(['unit_diamonds' => 1000, 'unit_amount' => '1.0000', 'host_percent' => null, 'agency_amount' => null, 'bd_amount' => null]);
        $this->coinPrice('1000');

        $card = app(UnitTargetStats::class)->forHost(User::factory()->create(), $this->at);

        $this->assertSame('0.0000', $card['host_amount_per_unit']);
    }

    private function version(array $columns): void
    {
        DB::table('unit_target_policies')->insert(array_merge([
            'agency_percent' => 0, 'bd_percent' => 0,
            'effective_from' => $this->at->copy()->subDay(), 'created_at' => now(), 'updated_at' => now(),
        ], $columns));
    }

    private function coinPrice(string $coins): void
    {
        foreach ([TargetDiamondsRateService::KEY, 'zones_coins'] as $key) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $coins]);
            Cache::forget($key);
        }
        app()->forgetScopedInstances();
    }
}
