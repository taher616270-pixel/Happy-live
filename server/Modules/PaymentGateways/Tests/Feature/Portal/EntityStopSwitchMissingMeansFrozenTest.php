<?php

namespace Modules\PaymentGateways\Tests\Feature\Portal;

use App\Helpers\Common;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\AdminPositions\Services\EntityWalletService;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Country\Entities\CountryAccount;
use Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;
use Tests\TestCase;

/**
 * #502: the entity-layer freeze switches are fail-closed - a key that is not in `settings` means FROZEN, and every outbound entity move
 * (debit, the region -> country sale, the country's sale to a charge agency) is refused with the freeze message and moves
 * nothing. This is the behaviour a fresh database shows; OpensEntityStopSwitches is what tests use to get past it, and it must add only
 * the rows that are missing and take back exactly those.
 */
class EntityStopSwitchMissingMeansFrozenTest extends TestCase
{
    use DatabaseTransactions;
    use OpensEntityStopSwitches;
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    /** this class runs in a transaction: it has no business leaving a row, or taking a seeded one, behind */
    protected static function leaksAreErrors(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    private const KEYS = ['region_entity_stop_charge', 'country_entity_stop_charge'];

    private function removeSwitches(): void
    {
        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        foreach (self::KEYS as $key) {
            Cache::forget($key);
            Cache::forget('settings.' . $key);
        }
        Cache::flush();
    }

    private function admin(string $type, array $extra = []): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'qa-sw-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-SW', 'type' => $type, 'di' => 0,
            'is_frozen_wallet' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function country(int $coins): int
    {
        return DB::table('countries')->insertGetId(['name' => 'QA-SW-C-' . uniqid(), 'e_name' => 'QA-SW', 'status' => 1, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function totals(): array
    {
        return [
            'regions' => (string) DB::table('regions')->sum('coins'),
            'countries' => (string) DB::table('countries')->sum('coins'),
            'di' => (string) DB::table('admin_users')->sum('di'),
            'charges' => DB::table('charges')->count(),
            'legs' => DB::table('shipping_admin_transactions')->count(),
        ];
    }

    private function assertRefusedAsFrozen(callable $move): void
    {
        $before = $this->totals();

        try {
            $move();
            $this->fail('the move was not refused');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('paymentgateways::api_responses.freez_charge'), $e->getMessage());
        }

        $this->assertSame($before, $this->totals(), 'a refused move changed a balance or wrote a ledger row');
    }

    public function test_a_missing_switch_reads_as_frozen(): void
    {
        $this->removeSwitches();

        foreach (self::KEYS as $key) {
            $this->assertTrue(Common::stopSwitch($key), "{$key} absent must read as frozen");
        }
    }

    public function test_every_outbound_entity_move_is_refused_while_the_switches_are_missing(): void
    {
        $this->removeSwitches();

        $regionManager = $this->admin('region');
        $regionId = DB::table('regions')->insertGetId(['name' => 'QA-SW-R-' . uniqid(), 'manager_id' => $regionManager, 'coins' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        $countryId = $this->country(1000);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);
        $countryManager = $this->admin('country', ['country_id' => $countryId]);
        $agency = DB::table('agencies')->insertGetId(['name' => 'qa-sw-ag-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => 50, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertRefusedAsFrozen(fn () => app(EntityWalletService::class)->transferRegionToCountry($regionId, $countryId, 100, $regionManager));
        $this->assertRefusedAsFrozen(fn () => app(ShippingAgencyCoinsEngine::class)->sellToAgency(
            CountryAccount::find($countryManager),
            ShippingAgency::find($agency),
            100,
            'qa-sw-missing'
        ));
    }

    public function test_the_helper_adds_only_the_missing_rows_and_removes_exactly_those(): void
    {
        $this->removeSwitches();
        // one switch already exists with a value the helper must neither overwrite nor remove
        DB::table('settings')->insert(['key' => 'region_entity_stop_charge', 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);

        $this->openEntityStopSwitches();

        $this->assertSame('1', DB::table('settings')->where('key', 'region_entity_stop_charge')->value('value'), 'an existing value is never overwritten');
        $this->assertSame('0', DB::table('settings')->where('key', 'country_entity_stop_charge')->value('value'));

        $this->closeEntityStopSwitches();

        $this->assertSame(1, DB::table('settings')->whereIn('key', self::KEYS)->count(), 'only the row it left alone remains');
        $this->assertSame('1', DB::table('settings')->where('key', 'region_entity_stop_charge')->value('value'), 'the one that was already there stays');
    }

    public function test_the_helper_registers_its_cleanup_once_for_the_end_of_the_test(): void
    {
        $this->removeSwitches();
        $count = fn () => count((new \ReflectionProperty(\Illuminate\Foundation\Testing\TestCase::class, 'beforeApplicationDestroyedCallbacks'))->getValue($this));
        $before = $count();

        $this->openEntityStopSwitches();
        $this->assertSame($before + 1, $count(), 'tearDown takes the added rows back, also for a test that commits');

        $this->openEntityStopSwitches();
        $this->assertSame($before + 1, $count(), 'asking twice registers it once');
    }
}
