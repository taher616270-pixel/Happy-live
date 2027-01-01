<?php

namespace Modules\Vip\Tests\Feature\Vip;

use Modules\Mall\Repositories\WareRepository;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Entities\VipPrivilege;
use Modules\Vip\Helpers\VipCommon;
use Tests\TestCase;

/**
 * Owner decision, voice-room/meow-live-backend#329: a VIP level can point to
 * an item that already exists in the store (get_type 4/6) instead of forcing
 * an exclusive, unsellable copy (get_type 1). Before this, every read path
 * that grants/shows a level's wares hardcoded `get_type = 1`, so a level
 * linked to a store item granted nothing at all.
 *
 * Three regressions found and fixed alongside the headline gap, all
 * consequences of the SAME `level` column now being set on a REAL,
 * independently-sellable store row instead of only ever on a throwaway
 * exclusive one:
 *  1. `packs.get_type` used to copy the ware's own get_type - fine while a
 *     VIP grant could only ever be get_type 1, wrong once it can be 4/6: the
 *     existing-pack lookup is hardcoded to get_type=1, so a linked store
 *     item's pack row would never be found again and a fresh duplicate was
 *     created on every re-activation.
 *  2. OVip::boot()'s `deleting` hook deleted every ware at the level with no
 *     get_type check - deleting a VIP level would have deleted a linked REAL
 *     store item outright.
 *  3. VipPrivilegeFormService::handleSaving() looked up only get_type=1 wares
 *     to reactivate on save, so saving a level's privileges again would find
 *     nothing, and create a brand-new EXCLUSIVE duplicate for the same type
 *     right next to the (now deactivated) linked store item.
 */
class VipCanGrantAStoreItemTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_activating_a_vip_grants_the_linked_store_item_to_the_user',
        'test_deleting_a_vip_level_still_deletes_its_own_exclusive_ware',
        'test_deleting_a_vip_level_unlinks_but_does_not_delete_a_linked_store_item',
        'test_reactivating_the_same_vip_does_not_duplicate_the_granted_pack',
        'test_resaving_vip_privileges_reactivates_the_linked_item_instead_of_duplicating_it',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        foreach (['wares', 'o_vips', 'vip_privileges', 'vip_prev', 'users_vips', 'packs'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    private const WARE_TYPE = 4; // avatar frame

    private function storeFrame(): Ware
    {
        return Ware::create([
            'get_type'   => 4, // purchase - a REAL, independently-sellable store item
            'type'       => self::WARE_TYPE,
            'name'       => 'QA-STORE-FRAME-' . uniqid(),
            'price'      => 500,
            'enable'     => 1,
            'expire'     => 30,
            'show_img'   => '1.png',
            'level'      => null, // not linked to any VIP level yet
        ]);
    }

    private function vipLevel(): OVip
    {
        // wares.level and o_vips.level are unsignedTinyInteger (max 255).
        return OVip::create([
            'name'   => 'QA-VIP-' . uniqid(),
            'level'  => random_int(100, 250),
            'price'  => 1000,
            'expire' => 30,
            'img'    => 'qa/vip.png',
        ]);
    }

    private function linkFrameToLevel(Ware $ware, OVip $vip): void
    {
        // The exact mutation OvipGiftTapController::linkExistingWare() makes
        // - a plain field update, no new row and no change to get_type/enable,
        // so the item stays exactly as purchasable in the store as before.
        $ware->update(['level' => $vip->level, 'is_active_for_vip' => 1]);
    }

    private function privilegeFor(OVip $vip): VipPrivilege
    {
        $id = DB::table('vip_privileges')->insertGetId([
            'name'       => 'QA-PRIV-' . uniqid(),
            'type'       => self::WARE_TYPE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vip->privilegs()->attach($id);

        return VipPrivilege::find($id);
    }

    private function activate(UserVip $userVip): void
    {
        VipCommon::handleVipActivation($userVip->fresh());
    }

    public function test_ware_repository_returns_a_linked_store_item_for_the_level(): void
    {
        $vip = $this->vipLevel();
        $ware = $this->storeFrame();
        $this->linkFrameToLevel($ware, $vip);

        $result = (new WareRepository())->getOVip([$vip->level], [self::WARE_TYPE]);

        $this->assertTrue(
            $result->contains('id', $ware->id),
            'a store item linked to a VIP level must be returned by the VIP wares lookup'
        );
    }

    public function test_ware_repository_never_returns_an_unlinked_store_item(): void
    {
        $vip = $this->vipLevel();
        $unlinked = $this->storeFrame(); // never linked - level stays null

        $result = (new WareRepository())->getOVip([$vip->level], [self::WARE_TYPE]);

        $this->assertFalse(
            $result->contains('id', $unlinked->id),
            'a plain, unlinked store item must never be granted by a VIP level just because get_type is now allowed'
        );
    }

    public function test_activating_a_vip_grants_the_linked_store_item_to_the_user(): void
    {
        $vip = $this->vipLevel();
        $ware = $this->storeFrame();
        $this->linkFrameToLevel($ware, $vip);
        $this->privilegeFor($vip);

        $user = User::factory()->create();
        $userVip = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id,
            'expire' => null, 'days' => 30, 'qty' => 1, 'price' => $vip->price, 'total' => $vip->price,
            'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        $this->activate($userVip);

        $this->assertSame(
            1,
            DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware->id)->count(),
            'the linked store item was not granted to the user on VIP activation'
        );
    }

    /**
     * RED before the fix: `packs.get_type` was written as $ware->get_type
     * (4, "purchase") instead of 1 ("vip automatic acquisition"). The
     * existing-pack lookup in EloquentVipBag::giveOne() is hardcoded to get_type=1,
     * so it would never find that row again on a second activation and would
     * insert a second one instead.
     */
    public function test_reactivating_the_same_vip_does_not_duplicate_the_granted_pack(): void
    {
        $vip = $this->vipLevel();
        $ware = $this->storeFrame();
        $this->linkFrameToLevel($ware, $vip);
        $this->privilegeFor($vip);

        $user = User::factory()->create();
        $userVip = UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id,
            'expire' => null, 'days' => 30, 'qty' => 1, 'price' => $vip->price, 'total' => $vip->price,
            'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);

        $this->activate($userVip); // initial activation (using: 0 -> 1)
        $this->activate($userVip); // reactivation (using: 1)

        $this->assertSame(
            1,
            DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware->id)->count(),
            'reactivating the same VIP created a second pack row for the same linked store item'
        );

        $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware->id)->first();
        $this->assertSame(
            1,
            (int) $pack->get_type,
            'packs.get_type must record HOW the user obtained this copy (1 = via VIP), not the underlying ware\'s own get_type'
        );
    }

    /**
     * RED before the fix: OVip::boot()'s `deleting` hook deleted every ware
     * whose `level` matched, with no get_type check - a linked REAL store
     * item would have been deleted along with the VIP level that merely
     * pointed to it.
     */
    public function test_deleting_a_vip_level_unlinks_but_does_not_delete_a_linked_store_item(): void
    {
        $vip = $this->vipLevel();
        $ware = $this->storeFrame();
        $this->linkFrameToLevel($ware, $vip);

        $vip->delete();

        $fresh = Ware::find($ware->id);
        $this->assertNotNull($fresh, 'deleting a VIP level deleted a REAL store item it only pointed to');
        $this->assertNull($fresh->level, 'the store item must be unlinked from the deleted level');
        $this->assertSame(0, (int) $fresh->is_active_for_vip);
        $this->assertSame(1, (int) $fresh->enable, 'the store item must stay exactly as purchasable as it was before');
    }

    /**
     * An exclusive (get_type=1) ware is still this level's own row, not a
     * shared store item - deleting the level must still delete it, exactly
     * as before this card.
     */
    public function test_deleting_a_vip_level_still_deletes_its_own_exclusive_ware(): void
    {
        $vip = $this->vipLevel();
        $exclusive = Ware::create([
            'get_type' => 1,
            'type'     => self::WARE_TYPE,
            'name'     => 'QA-EXCLUSIVE-' . uniqid(),
            'level'    => $vip->level,
            'enable'   => 1,
            'expire'   => 0,
            'is_active_for_vip' => 1,
        ]);

        $vip->delete();

        $this->assertNull(Ware::find($exclusive->id), 'an exclusive VIP-only ware must still be deleted with its level');
    }

    /**
     * RED before the fix: VipPrivilegeFormService's reactivation lookup was
     * hardcoded to get_type=1, so re-saving a level's privileges (with the
     * same type still selected) would find nothing for a linked store item
     * and create a brand-new EXCLUSIVE duplicate for the same type - exactly
     * the duplication #329 exists to prevent.
     */
    public function test_resaving_vip_privileges_reactivates_the_linked_item_instead_of_duplicating_it(): void
    {
        $vip = $this->vipLevel();
        $ware = $this->storeFrame();
        $this->linkFrameToLevel($ware, $vip);
        $privilege = $this->privilegeFor($vip);

        request()->merge(['level' => $vip->level, 'privilegs' => [$privilege->id]]);

        $form = new \Encore\Admin\Form(new Ware());

        (new \Modules\Vip\Services\VipPrivilegeFormService())->handleSaving($form);

        $waresAtLevel = Ware::where('level', $vip->level)->where('type', self::WARE_TYPE)->get();

        $this->assertCount(
            1,
            $waresAtLevel,
            'saving the level\'s privileges again must reactivate the linked store item, not create a duplicate exclusive ware'
        );
        $this->assertSame($ware->id, $waresAtLevel->first()->id);
        $this->assertSame(1, (int) $waresAtLevel->first()->is_active_for_vip);
    }
}
