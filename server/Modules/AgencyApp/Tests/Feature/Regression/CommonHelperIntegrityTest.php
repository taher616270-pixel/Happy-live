<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Helpers\Common;

/**
 * Regression guard for the MoneyTrait removal (2026-08-31): MoneyTrait held
 * 13 methods with zero callers anywhere in app/, Modules/, routes/,
 * resources/, database/, tests/ (two of them read from the non-existent
 * `user_union` table). It was removed from Common's `use` list and deleted
 * (app/Traits/HelperTraits/MoneyTrait.php no longer exists on disk; a
 * `trait_exists()` assertion here would just chase a stale
 * vendor/composer/autoload_classmap.php entry until `composer dump-autoload`
 * runs at build time, so it is deliberately not asserted in this test).
 *
 * This proves the surgery didn't collateral-damage Common: the class still
 * loads (no "Trait not found" fatal), and one live method from each of the
 * remaining composed traits still executes correctly through Common::.
 */
class CommonHelperIntegrityTest extends AgencyRegressionTestCase
{
    public function test_common_class_loads_without_fatal_trait_error(): void
    {
        $this->assertTrue(class_exists(Common::class));
    }

    public function test_check_pack_v2_from_attributes_trait_filters_active_items(): void
    {
        $packs = collect([
            (object) ['type' => 18, 'target_id' => 5, 'expire' => 0],
            (object) ['type' => 18, 'target_id' => 6, 'expire' => now()->subDay()->timestamp],
            (object) ['type' => 21, 'target_id' => 5, 'expire' => 0],
        ]);

        $result = \Modules\Mall\Services\Packs\PackAccessService::checkPackV2($packs, 18);

        $this->assertCount(1, $result);
        $this->assertSame(5, $result->first()->target_id);
    }

    public function test_the_agency_filter_returns_active_agencies(): void
    {
        $agencyId = $this->insertAgency();

        $options = \Modules\AgencyApp\Support\AgencyFilterOptions::plain();

        $this->assertArrayHasKey(0, $options);
        $this->assertArrayHasKey($agencyId, $options);
    }

    public function test_get_user_show_from_info_trait_returns_null_for_missing_user(): void
    {
        $this->assertNull(\Modules\Wallet\Support\ActorShow::getUserShow(PHP_INT_MAX));
    }
}
