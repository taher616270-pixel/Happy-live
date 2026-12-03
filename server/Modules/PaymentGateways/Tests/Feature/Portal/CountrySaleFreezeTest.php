<?php

namespace Modules\PaymentGateways\Tests\Feature\Portal;

use Modules\PaymentGateways\Exceptions\ShippingWalletFrozenException;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Country\Entities\CountryAccount;
use Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;
use Tests\TestCase;

/**
 * #502: Country -> charge agency sale (ShippingAgencyCoinsEngine::sellToAgency, reached from CountrySellsToAgencyController) reads the
 * seller's is_frozen_wallet inside the transaction, under a row lock taken after the country row. Pinned: refused when the account is
 * frozen (nothing moves, no ledger leg), allowed when not, a freeze that lands after the country row is locked is seen, the lock order
 * countries -> admin_users(actor) -> agencies, and the controller no longer carries its own copy.
 */
class CountrySaleFreezeTest extends TestCase
{
    use DatabaseTransactions;
    use OpensEntityStopSwitches;

    protected function setUp(): void
    {
        parent::setUp();

        // a DB::listen written in this module is gated by the feature's own switch, read with a query: warm it before any listener exists
        \App\Support\FeatureSwitch::isOn('payment_gateways');
        $this->openEntityStopSwitches();
    }

    /** @return array{manager: CountryAccount, agency: ShippingAgency, country: int} */
    private function world(int $coins = 1000, int $agencyCoins = 50): array
    {
        $country = DB::table('countries')->insertGetId(['name' => 'QA-CF-' . uniqid(), 'e_name' => 'QA-CF', 'status' => 1, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
        $manager = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cf-m-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-CF-M', 'type' => 'country', 'country_id' => $country,
            'di' => 0, 'is_frozen_wallet' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $agency = DB::table('agencies')->insertGetId(['name' => 'qa-cf-ag-' . uniqid(), 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => $agencyCoins, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);

        return ['manager' => CountryAccount::find($manager), 'agency' => ShippingAgency::find($agency), 'country' => $country];
    }

    private function freeze(int $adminId): void
    {
        DB::table('admin_users')->where('id', $adminId)->update(['is_frozen_wallet' => 1]);
    }

    private function snapshot(array $w): array
    {
        return [
            'country' => (int) DB::table('countries')->where('id', $w['country'])->value('coins'),
            'agency' => (int) DB::table('agencies')->where('id', $w['agency']->id)->value('coins'),
            'legs' => DB::table('shipping_admin_transactions')->count(),
        ];
    }

    private function sell(array $w, string $uid, int $coins = 300): bool
    {
        return app(ShippingAgencyCoinsEngine::class)->sellToAgency($w['manager'], $w['agency'], $coins, $uid);
    }

    public function test_a_frozen_account_cannot_sell_and_nothing_moves(): void
    {
        $w = $this->world();
        $this->freeze($w['manager']->id);
        $before = $this->snapshot($w);

        try {
            $this->sell($w, 'qa-cf-frozen');
            $this->fail('the sale was not refused');
        } catch (ShippingWalletFrozenException $e) {
            $this->assertSame(__('your wallet frozen.'), $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot($w), 'no coin moved and no ledger leg was written');
    }

    public function test_an_unfrozen_account_sells_and_the_coins_are_conserved(): void
    {
        $w = $this->world();
        $before = $this->snapshot($w);

        $this->assertTrue($this->sell($w, 'qa-cf-ok'));

        $after = $this->snapshot($w);
        $this->assertSame(700, $after['country']);
        $this->assertSame(350, $after['agency']);
        $this->assertSame($before['country'] + $before['agency'], $after['country'] + $after['agency'], 'no coin created or lost');
        $this->assertSame($before['legs'] + 2, $after['legs'], 'out leg and in leg');
    }

    public function test_the_flag_is_read_inside_the_transaction_not_from_the_model_loaded_before_it(): void
    {
        $w = $this->world();
        $this->assertFalse((bool) $w['manager']->is_frozen_wallet);

        $this->freeze($w['manager']->id); // the owner freezes after the controller loaded the model

        $this->assertFalse((bool) $w['manager']->is_frozen_wallet, 'the stale model still says unfrozen: a check on it would let this through');
        $this->expectException(ShippingWalletFrozenException::class);
        $this->sell($w, 'qa-cf-stale');
    }

    public function test_a_freeze_that_lands_after_the_country_row_is_locked_is_seen(): void
    {
        $w = $this->world();
        $before = $this->snapshot($w);
        $done = false;
        DB::listen(function ($query) use (&$done, $w) {
            if (!$done && stripos($query->sql, 'for update') !== false && stripos($query->sql, 'from `countries`') !== false) {
                $done = true;
                DB::table('admin_users')->where('id', $w['manager']->id)->update(['is_frozen_wallet' => 1]);
            }
        });

        try {
            $this->sell($w, 'qa-cf-late');
            $this->fail('a freeze committed after the country lock was not seen');
        } catch (ShippingWalletFrozenException) {
            // expected
        }

        $this->assertSame($before, $this->snapshot($w));
    }

    public function test_the_locks_are_taken_countries_then_the_actor_then_the_agency(): void
    {
        $w = $this->world();
        $locking = [];
        $bindings = [];
        DB::listen(function ($query) use (&$locking, &$bindings) {
            if (stripos($query->sql, 'for update') !== false) {
                $locking[] = $query->sql;
                $bindings[] = $query->bindings;
            }
        });

        $this->sell($w, 'qa-cf-order');

        $tables = array_map(fn ($sql) => preg_match('/from [`"]?(\w+)[`"]?/i', $sql, $m) ? $m[1] : $sql, $locking);
        $this->assertSame(['countries', 'admin_users', 'agencies'], array_slice($tables, -3), 'countries -> admin_users (actor flag) -> agencies (the receiver)');
        $this->assertStringContainsString('order by `id`', strtolower($locking[count($locking) - 2]), 'the actor rows are locked in id order');
        $this->assertSame([$w['manager']->id], array_map('intval', $bindings[count($bindings) - 2]), 'the actor is the seller');
        $this->assertSame($w['agency']->id, (int) $bindings[count($bindings) - 1][0]);
    }

    public function test_an_agency_frozen_after_the_controller_check_is_refused_under_the_lock(): void
    {
        $w = $this->world();
        $before = $this->snapshot($w);
        // the controller read the agency unfrozen; the freeze commits before the engine locks the row
        DB::table('agencies')->where('id', $w['agency']->id)->update(['is_frozen' => 1]);
        $this->assertSame(0, (int) $w['agency']->is_frozen, 'control: the model the controller holds still says unfrozen');

        try {
            $this->sell($w, 'qa-cf-agency-frozen');
            $this->fail('a frozen agency was sold to');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('it_agency_freez_charge'), $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot($w), 'nothing moved and no ledger leg was written');
    }

    public function test_the_controller_carries_no_copy_of_the_check(): void
    {
        $source = (string) file_get_contents(base_path('Modules/PaymentGateways/Http/Controllers/Panel/CountrySellsToAgencyController.php'));

        $this->assertStringNotContainsString('is_frozen_wallet', $source, 'the freeze is the money engine\'s, under lock');
    }
}
