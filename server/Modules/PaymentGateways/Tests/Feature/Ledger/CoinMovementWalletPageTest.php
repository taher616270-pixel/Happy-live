<?php

namespace Modules\PaymentGateways\Tests\Feature\Ledger;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Wallet\Enum\UserTypeEnum;
use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\AdminPositions\Services\EntityWalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "محفظة المنطقة/الدولة" end-to-end (#339, step 2/3). Fails on origin/main:
 * the old index() never showed the admin top-up leg at all (the verified
 * gap — see CoinMovementQueryScopeTest) and always rendered the now-removed
 * «إجمالي الشحنات/المصروف» InfoBoxes.
 */
class CoinMovementWalletPageTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['regions', 'region_countries', 'charges', 'shipping_admin_transactions'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing.");
            }
        }
    }

    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function grantAndLogin(int $adminId, string $roleType): void
    {
        $roleId = $this->adminRoleId('qa-cmwp-' . $roleType . '-' . uniqid(), ['type' => $roleType]);
        foreach (['browse-coin-recharge', 'show-coin-recharge'] as $slug) {
            DB::table('admin_role_permissions')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $this->permissionId($slug),
            ]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($adminId), 'admin');
    }

    private function makeRegionManager(): array
    {
        $managerId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cmwp-region-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CMWP-Region', 'type' => 'region', 'di' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-CMWP-Region-' . uniqid(), 'manager_id' => $managerId, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$managerId, $regionId];
    }

    private function makeCountryRow(): int
    {
        $row = ['name' => 'QA-CMWP-Country-' . uniqid(), 'e_name' => 'QA-CMWP-Country', 'coins' => 0];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'W-' . uniqid(), 'iso3' => 'W3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return DB::table('countries')->insertGetId($row);
    }

    private function makeCountryManager(int $countryRowId): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => 'qa-cmwp-country-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CMWP-Country', 'type' => 'country', 'country_id' => $countryRowId, 'di' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_region_wallet_page_shows_the_admin_topup_and_hides_the_removed_totals_cards(): void
    {
        [$managerId, $regionId] = $this->makeRegionManager();
        $this->grantAndLogin($managerId, 'region');

        // admin -> region top-up: the verified gap.
        DB::table('charges')->insert([
            'charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $regionId, 'user_type' => UserTypeEnum::REGION,
            'amount' => 777, 'amount_type' => EntityWalletService::ENTITY_LEDGER, 'usd' => 0, 'balance_before' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/region/charges');

        $response->assertOk();
        $response->assertSee('777');
        $response->assertDontSee('total charges');
        $response->assertDontSee('total spent');
    }

    public function test_region_wallet_page_never_shows_a_sibling_regions_topup(): void
    {
        [$managerId, ] = $this->makeRegionManager();
        $this->grantAndLogin($managerId, 'region');

        [, $otherRegionId] = $this->makeRegionManager();
        DB::table('charges')->insert([
            'charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $otherRegionId, 'user_type' => UserTypeEnum::REGION,
            'amount' => 424242, 'amount_type' => EntityWalletService::ENTITY_LEDGER, 'usd' => 0, 'balance_before' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/region/charges');

        $response->assertOk();
        $response->assertDontSee('424242');
    }

    public function test_country_wallet_page_shows_admin_topup_and_shipping_funding_leg(): void
    {
        $countryRowId = $this->makeCountryRow();
        $managerId = $this->makeCountryManager($countryRowId);
        $this->grantAndLogin($managerId, 'country');

        DB::table('charges')->insert([
            'charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $countryRowId, 'user_type' => UserTypeEnum::COUNTRY,
            'amount' => 888, 'amount_type' => EntityWalletService::ENTITY_LEDGER, 'usd' => 0, 'balance_before' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('shipping_admin_transactions')->insert([
            'operation_key' => 'qa-cmwp-' . uniqid(), 'type' => ShippingAdminTransaction::FUND_OUT, 'operation' => 'fund',
            'sender_type' => 'country_manager', 'sender_id' => $managerId,
            'receiver_type' => 'shipping_super_admin', 'receiver_id' => 5,
            'coins' => 333, 'before_amount' => 0, 'after_amount' => 333, 'country_id' => $countryRowId, 'created_by' => $managerId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/country/charges');

        $response->assertOk();
        $response->assertSee('888');
        $response->assertSee('333');
        $response->assertDontSee('total charges');
        $response->assertDontSee('total spent');
    }

    public function test_country_wallet_page_never_shows_a_sibling_countrys_funding_leg(): void
    {
        $countryRowId = $this->makeCountryRow();
        $managerId = $this->makeCountryManager($countryRowId);
        $this->grantAndLogin($managerId, 'country');

        $otherCountryRowId = $this->makeCountryRow();
        $otherManagerId = $this->makeCountryManager($otherCountryRowId);
        DB::table('shipping_admin_transactions')->insert([
            'operation_key' => 'qa-cmwp-' . uniqid(), 'type' => ShippingAdminTransaction::FUND_OUT, 'operation' => 'fund',
            'sender_type' => 'country_manager', 'sender_id' => $otherManagerId,
            'receiver_type' => 'shipping_super_admin', 'receiver_id' => 5,
            'coins' => 51515199, 'before_amount' => 0, 'after_amount' => 51515199, 'country_id' => $otherCountryRowId, 'created_by' => $otherManagerId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->get('/country/charges');

        $response->assertOk();
        $response->assertDontSee('51515199');
    }
}
