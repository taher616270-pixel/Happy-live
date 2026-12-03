<?php

namespace Modules\Mall\Tests\Feature\Store;

use Modules\Mall\Admin\Actions\WareDedicateAction;
use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\SpecialId\Entities\SpecialHistory;
use Modules\Mall\Providers\MallServiceProvider;
use Modules\Mall\Services\StoreKindHooks;
use Tests\TestCase;

/** The store's panel entries live in its provider, not in the base policy, with the same values as before the move */
final class StoreHandleActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HandleActionRegistry::flush();
        StoreKindHooks::flush();
    }

    protected function tearDown(): void
    {
        HandleActionRegistry::flush();
        parent::tearDown();
    }

    public function test_without_the_store_its_entries_are_not_in_the_merged_lists(): void
    {
        $this->assertArrayNotHasKey(WareDedicateAction::class, HandleActionPolicy::actions());
        foreach (['Modules\Mall\Admin\Actions\DeletePackAction', 'Modules\Mall\Admin\Actions\EditPackExpireAction'] as $a) {
            $this->assertArrayNotHasKey($a, HandleActionPolicy::actions());
        }
        foreach ([Ware::class, Pack::class, SpecialHistory::class] as $m) {
            $this->assertArrayNotHasKey($m, HandleActionPolicy::deletePermissions());
        }
    }

    public function test_the_store_registers_them_with_the_exact_old_values(): void
    {
        \Modules\SpecialId\Providers\SpecialIdServiceProvider::registerStoreKind();
        MallServiceProvider::registerHandleActions();
        \Modules\Mall\Providers\MallServiceProvider::registerBagHandleActions();

        $this->assertSame(['models' => null, 'permissions' => null], HandleActionPolicy::actions()[WareDedicateAction::class]);
        // the Packs tab of the agencies' screen and its two actions are that screen's, not the store's
        $this->assertArrayNotHasKey('Modules\\Mall\\Admin\\Actions\\DeletePackAction', HandleActionPolicy::actions());
        $this->assertArrayNotHasKey(Pack::class, HandleActionPolicy::deletePermissions());
        $this->assertSame('details-of-unique-identifiers', HandleActionPolicy::deletePermissions()[SpecialHistory::class]);
        $this->assertSame([
            'wares' => ['get_type' => ['not_in' => [1]]],
            'wares-vips' => ['get_type' => ['in' => [1]]],
        ], HandleActionPolicy::deletePermissions()[Ware::class]);
    }

    public function test_without_the_special_id_the_store_asks_nothing_more_for_a_ware_delete(): void
    {
        MallServiceProvider::registerHandleActions();

        $this->assertSame([
            'wares' => ['get_type' => ['not_in' => [1]]],
            'wares-vips' => ['get_type' => ['in' => [1]]],
        ], HandleActionPolicy::deletePermissions()[Ware::class]);
        $this->assertArrayNotHasKey(SpecialHistory::class, HandleActionPolicy::deletePermissions());
    }
}
