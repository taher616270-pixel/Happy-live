<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Modules\Mall\Services\PackService;
use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\Wear\WearException;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Repositories\UserVipRepository;
use Tests\TestCase;

/**
 * #607: every path that puts something on goes through WearService, so the pack, the others of its type and
 * users.dress_N change together. One test per writer, each from the shape that writer used to leave behind.
 */
class WearWritersTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_grant_that_does_not_open_the_item_wears_nothing',
        'test_a_grant_that_opens_the_item_puts_it_on_and_takes_the_old_one_off',
        'test_a_vip_that_starts_puts_its_item_on_through_the_writer_and_ending_it_clears_the_column',
        'test_the_bag_puts_on_what_the_user_picked_and_takes_the_vips_off',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'WEARWR', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type, array $extra = []): Ware
    {
        return Ware::create($extra + ['name' => 'WEARWR-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => '1.png']);
    }

    private function pack(User $user, Ware $ware, array $extra = []): Pack
    {
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $ware->type, 'target_id' => $ware->id, 'is_used' => 0, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    private function dress(User $user, string $col): ?int
    {
        $v = DB::table('users')->where('id', $user->id)->value($col);

        return $v === null ? null : (int) $v;
    }

    /** @return list<int> */
    private function used(User $user, int $type): array
    {
        return Pack::query()->where('user_id', $user->id)->where('type', $type)->where('is_used', 1)->orderBy('id')->pluck('id')->all();
    }

    private function vipWithBubble(): array
    {
        $vip = OVip::create(['name' => 'QA-VIP-' . uniqid(), 'level' => random_int(100, 250), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $ware = $this->ware(5, ['get_type' => 1, 'level' => $vip->level, 'is_active_for_vip' => 1]);
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'QA-PRIV-' . uniqid(), 'type' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $vip->privilegs()->attach($priv);

        return [$vip, $ware];
    }

    private function userVip(User $user, OVip $vip): UserVip
    {
        return UserVip::create([
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id, 'expire' => null, 'days' => 30, 'qty' => 1,
            'price' => $vip->price, 'total' => $vip->price, 'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);
    }

    // ---- grants (DedicateAction, rewards): UserCommon::addWareToUser ----

    public function test_a_grant_that_opens_the_item_puts_it_on_and_takes_the_old_one_off(): void
    {
        $user = $this->user();
        $oldWare = $this->ware(5);
        $old = $this->pack($user, $oldWare, ['is_used' => 1]);
        DB::table('users')->where('id', $user->id)->update(['dress_2' => $oldWare->id]);
        $new = $this->ware(5);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user->fresh(), $new, 7, null, 'dash-dedicate', 0, ['expire' => time() + 7 * 86400, 'is_used' => 1, 'using' => 1]));

        $newPack = Pack::query()->where('user_id', $user->id)->where('target_id', $new->id)->firstOrFail();
        $this->assertSame([$newPack->id], $this->used($user, 5), 'one worn bubble: the old one is off');
        $this->assertSame($new->id, $this->dress($user, 'dress_2'), 'and the column says the same');
        $this->assertSame(0, (int) $old->fresh()->is_used);
    }

    public function test_a_grant_that_does_not_open_the_item_wears_nothing(): void
    {
        $user = $this->user();
        $ware = $this->ware(5);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'dash-dedicate', 0));

        $this->assertSame([], $this->used($user, 5));
        $this->assertNull($this->dress($user, 'dress_2'));
    }

    public function test_a_wear_that_fails_inside_a_grant_does_not_cancel_the_grant(): void
    {
        $user = $this->user();
        $ended = $this->pack($user, $this->ware(5), ['expire' => time() - 100]);

        $result = DB::transaction(function () use ($user, $ended) {
            $quiet = app(WearService::class)->wearQuietly($user, $ended, WearSource::Gift);   // cannot wear an ended pack
            DB::table('users')->where('id', $user->id)->update(['name' => 'WEARWR-AFTER']);   // the grant goes on

            return $quiet;
        });

        $this->assertNull($result);
        $this->assertSame('WEARWR-AFTER', DB::table('users')->where('id', $user->id)->value('name'), 'the work after the failed wear was kept');
    }

    // ---- the bag: PackService::usedPack / updateDress (takeOff) ----

    public function test_the_bag_puts_on_what_the_user_picked_and_takes_the_vips_off(): void
    {
        [$vip, $vipWare] = $this->vipWithBubble();
        $user = $this->user();
        $userVip = $this->userVip($user, $vip);
        VipCommon::handleVipActivation($userVip->fresh());
        $vipPack = Pack::query()->where('user_id', $user->id)->where('target_id', $vipWare->id)->firstOrFail();
        $bagWare = $this->ware(5);
        $bagPack = $this->pack($user, $bagWare);

        app(PackService::class)->usedPack($user->fresh(), $bagPack->id);

        $this->assertSame([$bagPack->id], $this->used($user, 5));
        $this->assertSame($bagWare->id, $this->dress($user, 'dress_2'));
        $this->assertSame(0, (int) $vipPack->fresh()->is_used, 'the bag took the VIP off');
    }

    public function test_the_bag_refuses_an_ended_pack_and_writes_nothing(): void
    {
        $user = $this->user();
        $worn = $this->ware(5);
        $wornPack = $this->pack($user, $worn, ['is_used' => 1]);
        DB::table('users')->where('id', $user->id)->update(['dress_2' => $worn->id]);
        $ended = $this->pack($user, $this->ware(5), ['expire' => time() - 5]);

        $this->expectExceptionMessage('Item not found');
        try {
            app(PackService::class)->usedPack($user->fresh(), $ended->id);
        } finally {
            $this->assertSame([$wornPack->id], $this->used($user, 5));
            $this->assertSame($worn->id, $this->dress($user, 'dress_2'));
        }
    }

    public function test_take_off_takes_the_slot_to_a_pack_type_and_only_the_users_own_worn_pack(): void
    {
        $user = $this->user();
        $ware = $this->ware(5);
        $pack = $this->pack($user, $ware);
        app(WearService::class)->wear($user, $pack, WearSource::Bag);
        $service = app(PackService::class);

        $this->assertFalse($service->updateDress($user->fresh(), 28, null), 'slot 28 is not a dress slot');
        $this->assertFalse($service->updateDress($user->fresh(), 1, $pack->id), 'a bubble is not what slot 1 (frame) holds');
        $this->assertSame([$pack->id], $this->used($user, 5));

        $this->assertTrue($service->updateDress($user->fresh(), 2, null), 'slot 2 with no item takes off what is worn there');
        $this->assertSame([], $this->used($user, 5));
        $this->assertNull($this->dress($user, 'dress_2'));

        app(WearService::class)->wear($user->fresh(), $pack->fresh(), WearSource::Bag);
        $this->assertTrue($service->updateDress($user->fresh(), 2, $pack->id), 'with the item id it takes that pack off');
        $this->assertSame([], $this->used($user, 5));
        $this->assertNull($this->dress($user, 'dress_2'));
    }

    // ---- the VIP: activation, the VIP center's switch, deactivation ----

    public function test_a_vip_that_starts_puts_its_item_on_through_the_writer_and_ending_it_clears_the_column(): void
    {
        [$vip, $vipWare] = $this->vipWithBubble();
        $user = $this->user();
        $bagWare = $this->ware(5);
        $bag = $this->pack($user, $bagWare, ['is_used' => 1]);
        DB::table('users')->where('id', $user->id)->update(['dress_2' => $bagWare->id]);
        $userVip = $this->userVip($user, $vip);

        VipCommon::handleVipActivation($userVip->fresh());

        $vipPack = Pack::query()->where('user_id', $user->id)->where('target_id', $vipWare->id)->firstOrFail();
        $this->assertSame([$vipPack->id], $this->used($user, 5), 'the VIP took the bag\'s off');
        $this->assertSame($vipWare->id, $this->dress($user, 'dress_2'));
        $this->assertSame(0, (int) $bag->fresh()->is_used);

        VipCommon::deactivateVip($userVip->fresh());

        $this->assertSame([], $this->used($user, 5));
        $this->assertNull($this->dress($user, 'dress_2'), 'ending the VIP no longer leaves the column on its item');
    }

    public function test_wear_failures_are_wear_exceptions_so_callers_can_tell_them_apart(): void
    {
        $user = $this->user();
        $stranger = $this->pack($this->user(), $this->ware(5));

        $this->expectException(WearException::class);
        app(WearService::class)->wear($user, $stranger, WearSource::Bag);
    }
}
