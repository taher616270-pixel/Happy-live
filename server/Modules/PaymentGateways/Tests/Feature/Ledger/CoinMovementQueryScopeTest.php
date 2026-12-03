<?php

namespace Modules\PaymentGateways\Tests\Feature\Ledger;

use Modules\PaymentGateways\Tests\ChargeRegressionTestCase;

use App\Contracts\AdminRecordScope;
use Modules\Wallet\Enum\UserTypeEnum;
use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\Wallet\Services\Charges\CoinMovementQuery;
use Modules\Wallet\Services\Charges\CoinMovementScope;
use Modules\AdminPositions\Services\EntityWalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CoinMovementQuery / CoinMovementScope (#339 — "شحنات التطبيق" + محفظة
 * المنطقة/الدولة). Fails on origin/main: neither class exists there.
 *
 * Targets:
 *  - Territory scope (forRegionTerritory/forCountryTerritory) sees every
 *    movement type the owner listed: own outgoing, admin top-up (the
 *    verified gap the pre-existing wallet grids never showed), region-to-
 *    country transfer, agency-in-territory charges, shipping-super-admin
 *    layer legs — and EXCLUDES the same rows for a sibling region/country.
 *  - Entity scope (forRegionEntity/forCountryEntity) sees ONLY the entity's
 *    own movements: no agency/user/bd territory rows.
 *  - The entity-ledger's self-referential debit leg (charger_type ===
 *    user_type) never surfaces as a movement — it would otherwise duplicate
 *    the credit leg of the same transfer.
 */
class CoinMovementQueryScopeTest extends ChargeRegressionTestCase
{
    private CoinMovementQuery $query;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['regions', 'region_countries', 'charges', 'shipping_admin_transactions'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing.");
            }
        }
        $this->query = new CoinMovementQuery();
    }

    private function makeAdmin(string $type, ?int $countryId = null, ?int $parentId = null): int
    {
        return DB::table('admin_users')->insertGetId(array_filter([
            'email'   => 'qa-cm-' . $type . '-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-CM-' . $type,
            'type'       => $type,
            'di'         => 0,
            'country_id' => $countryId,
            'parent_id'  => $parentId,
            'created_at' => now(), 'updated_at' => now(),
        ], fn ($v) => $v !== null));
    }

    private function makeRegion(int $managerId): int
    {
        return DB::table('regions')->insertGetId([
            'name' => 'QA-CM-Region-' . uniqid(),
            'manager_id' => $managerId,
            'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeCountryRow(): int
    {
        $row = ['name' => 'QA-CM-Country-' . uniqid(), 'e_name' => 'QA-CM-Country', 'coins' => 0];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'C-' . uniqid(), 'iso3' => 'C3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }

        return DB::table('countries')->insertGetId($row);
    }

    private function linkCountryToRegion(int $regionId, int $countryId): void
    {
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertCharge(array $overrides): int
    {
        return DB::table('charges')->insertGetId(array_merge([
            'amount' => 100,
            'amount_type' => 1,
            'usd' => 0,
            'balance_before' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function insertShippingLeg(string $operationKey, string $type, string $operation, string $senderType, int $senderId, string $receiverType, int $receiverId, int $countryId): void
    {
        DB::table('shipping_admin_transactions')->insert([
            'operation_key' => $operationKey,
            'type' => $type,
            'operation' => $operation,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'receiver_type' => $receiverType,
            'receiver_id' => $receiverId,
            'coins' => 50,
            'before_amount' => 0,
            'after_amount' => 50,
            'country_id' => $countryId,
            'created_by' => $senderId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ───────────────────────── region territory ─────────────────────────

    public function test_region_territory_sees_own_outgoing_admin_topup_transfer_and_agency_in_scope(): void
    {
        $managerId = $this->makeAdmin('region');
        $regionId = $this->makeRegion($managerId);
        $countryId = $this->makeCountryRow();
        $this->linkCountryToRegion($regionId, $countryId);
        $agencyId = $this->insertAgency(['country_id' => $countryId]);

        // 1) own outgoing (legacy shape).
        $this->insertCharge(['charger_id' => $managerId, 'charger_type' => UserTypeEnum::REGION, 'user_id' => 999, 'user_type' => 'user']);
        // 2) admin -> region top-up (entity-ledger, the verified gap).
        $this->insertCharge(['charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $regionId, 'user_type' => UserTypeEnum::REGION, 'amount_type' => EntityWalletService::ENTITY_LEDGER]);
        // 3) region -> country transfer: self-referential debit leg + credit leg.
        $this->insertCharge(['charger_id' => $managerId, 'charger_type' => UserTypeEnum::REGION, 'user_id' => $regionId, 'user_type' => UserTypeEnum::REGION, 'amount' => -50, 'amount_type' => EntityWalletService::ENTITY_LEDGER]);
        $this->insertCharge(['charger_id' => $managerId, 'charger_type' => UserTypeEnum::REGION, 'user_id' => $countryId, 'user_type' => UserTypeEnum::COUNTRY, 'amount' => 50, 'amount_type' => EntityWalletService::ENTITY_LEDGER]);
        // 4) agency inside the region's territory charges a user.
        $this->insertCharge(['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => 999, 'user_type' => 'user']);

        $scope = CoinMovementScope::forRegionTerritory(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $types = $movements->pluck('type')->all();
        $this->assertContains('charge_other', $types, 'own outgoing (unmapped receiver falls back to charge_other)');
        $this->assertContains('admin_to_region', $types, 'admin top-up must be visible — this was the verified gap');
        $this->assertContains('region_to_country', $types);
        $this->assertContains('agency_to_user', $types);
        // Exactly one row for the transfer, not two: the self-referential debit
        // leg must never surface as its own movement.
        $this->assertSame(1, $movements->where('type', 'region_to_country')->count());
    }

    public function test_region_territory_excludes_a_sibling_regions_rows(): void
    {
        $managerId = $this->makeAdmin('region');
        $this->makeRegion($managerId);

        $otherManagerId = $this->makeAdmin('region');
        $this->makeRegion($otherManagerId);
        $this->insertCharge(['charger_id' => $otherManagerId, 'charger_type' => UserTypeEnum::REGION, 'user_id' => 999, 'user_type' => 'user']);

        $scope = CoinMovementScope::forRegionTerritory(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $this->assertTrue($movements->isEmpty(), 'a sibling region\'s own charge must not leak into this region\'s ledger.');
    }

    public function test_region_territory_excludes_an_agency_outside_its_countries(): void
    {
        $managerId = $this->makeAdmin('region');
        $regionId = $this->makeRegion($managerId);
        $countryId = $this->makeCountryRow();
        $this->linkCountryToRegion($regionId, $countryId);

        $foreignCountryId = $this->makeCountryRow(); // NOT linked to this region
        $foreignAgencyId = $this->insertAgency(['country_id' => $foreignCountryId]);
        $this->insertCharge(['charger_id' => $foreignAgencyId, 'charger_type' => 'agency', 'user_id' => 999, 'user_type' => 'user']);

        $scope = CoinMovementScope::forRegionTerritory(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $this->assertTrue($movements->isEmpty(), 'an agency outside every linked country must not leak in.');
    }

    // ───────────────────────── country territory ─────────────────────────

    public function test_country_territory_sees_own_outgoing_admin_topup_and_shipping_layer_legs(): void
    {
        $countryRowId = $this->makeCountryRow();
        $managerId = $this->makeAdmin('country', $countryRowId);
        $agencyId = $this->insertAgency(['country_id' => $countryRowId]);

        // own outgoing.
        $this->insertCharge(['charger_id' => $managerId, 'charger_type' => UserTypeEnum::COUNTRY, 'user_id' => $agencyId, 'user_type' => 'agency']);
        // admin -> country top-up.
        $this->insertCharge(['charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $countryRowId, 'user_type' => UserTypeEnum::COUNTRY, 'amount_type' => EntityWalletService::ENTITY_LEDGER]);
        // country -> shipping super admin (own funding leg, by sender_id).
        $this->insertShippingLeg('op-fund-' . uniqid(), ShippingAdminTransaction::FUND_OUT, 'fund', 'country_manager', $managerId, 'shipping_super_admin', 5, $countryRowId + 1000 /* deliberately NOT this country: FUND_OUT.country_id is the shipping admin's, not the funder's */);
        // shipping super admin -> an agency IN this country (by country_id).
        $this->insertShippingLeg('op-charge-' . uniqid(), ShippingAdminTransaction::CHARGE_OUT, 'charge', 'shipping_super_admin', 5, 'shipping_agency', $agencyId, $countryRowId);

        $scope = CoinMovementScope::forCountryTerritory(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $types = $movements->pluck('type')->all();
        $this->assertContains('admin_to_country', $types);
        $this->assertContains('country_to_shipping_admin', $types, 'must be found via sender_id even though FUND_OUT.country_id is unreliable');
        $this->assertContains('shipping_admin_to_agency', $types);
    }

    public function test_country_territory_excludes_a_sibling_countrys_rows(): void
    {
        $countryRowId = $this->makeCountryRow();
        $managerId = $this->makeAdmin('country', $countryRowId);

        $otherCountryRowId = $this->makeCountryRow();
        $otherManagerId = $this->makeAdmin('country', $otherCountryRowId);
        $this->insertCharge(['charger_id' => $otherManagerId, 'charger_type' => UserTypeEnum::COUNTRY, 'user_id' => 999, 'user_type' => 'user']);
        $this->insertShippingLeg('op-' . uniqid(), ShippingAdminTransaction::FUND_OUT, 'fund', 'country_manager', $otherManagerId, 'shipping_super_admin', 5, $otherCountryRowId);

        $scope = CoinMovementScope::forCountryTerritory(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $this->assertTrue($movements->isEmpty());
    }

    // ───────────────────────── entity scope (محفظة) ─────────────────────────

    public function test_region_entity_scope_excludes_territory_rows_but_keeps_own_and_topup(): void
    {
        $managerId = $this->makeAdmin('region');
        $regionId = $this->makeRegion($managerId);
        $countryId = $this->makeCountryRow();
        $this->linkCountryToRegion($regionId, $countryId);
        $agencyId = $this->insertAgency(['country_id' => $countryId]);

        $this->insertCharge(['charger_id' => $managerId, 'charger_type' => UserTypeEnum::REGION, 'user_id' => 999, 'user_type' => 'user']);
        $this->insertCharge(['charger_id' => 1, 'charger_type' => 'dash', 'user_id' => $regionId, 'user_type' => UserTypeEnum::REGION, 'amount_type' => EntityWalletService::ENTITY_LEDGER]);
        $this->insertCharge(['charger_id' => $agencyId, 'charger_type' => 'agency', 'user_id' => 999, 'user_type' => 'user']);

        $scope = CoinMovementScope::forRegionEntity(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $types = $movements->pluck('type')->all();
        $this->assertContains('charge_other', $types);
        $this->assertContains('admin_to_region', $types);
        $this->assertNotContains('agency_to_user', $types, 'the wallet page must show only the entity\'s OWN movements, not territory-wide agency rows.');
    }

    public function test_country_entity_scope_excludes_the_shipping_admin_to_agency_leg(): void
    {
        $countryRowId = $this->makeCountryRow();
        $managerId = $this->makeAdmin('country', $countryRowId);
        $agencyId = $this->insertAgency(['country_id' => $countryRowId]);

        $this->insertShippingLeg('op-fund-' . uniqid(), ShippingAdminTransaction::FUND_OUT, 'fund', 'country_manager', $managerId, 'shipping_super_admin', 5, $countryRowId);
        $this->insertShippingLeg('op-charge-' . uniqid(), ShippingAdminTransaction::CHARGE_OUT, 'charge', 'shipping_super_admin', 5, 'shipping_agency', $agencyId, $countryRowId);

        $scope = CoinMovementScope::forCountryEntity(app(AdminRecordScope::class)->accountScope($managerId));
        $movements = $this->query->fetch($scope);

        $types = $movements->pluck('type')->all();
        $this->assertContains('country_to_shipping_admin', $types, 'the country\'s own funding leg is its own movement.');
        $this->assertNotContains('shipping_admin_to_agency', $types, 'shipping-admin-to-agency is not this country\'s own movement.');
    }
}
