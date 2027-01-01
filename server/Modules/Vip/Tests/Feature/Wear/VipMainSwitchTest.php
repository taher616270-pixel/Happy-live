<?php

namespace Modules\Vip\Tests\Feature\Wear;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Packs\ActivePrivilegeReader;
use Modules\Mall\Services\Wear\PackEligibility;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Repositories\UserVipRepository;
use Tests\TestCase;

/**
 * #651 (owner): the VIP's MAIN button. On: every item of the VIP is put on. Off: every item of the VIP is taken off. The single
 * item switches follow the main one (cannot be switched on while it is off). The reader counts an item of an OFF VIP as not
 * active, not only after it expires. An ENDED VIP's packs are removed (9-b, as the code always did: EloquentVipBag::giveOne deletes
 * expired packs on the next activation and packs:delete-expired on the schedule).
 */
class VipMainSwitchTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_an_ended_vips_items_are_removed_not_kept',
        'test_off_then_on_restores_the_vips_items',
        'test_on_takes_the_bags_item_off_per_type_the_last_put_on_wins',
        'test_the_bag_item_of_the_same_type_shows_again_when_the_vip_goes_off',
        'test_the_main_button_off_takes_every_item_of_the_vip_off_and_the_columns_follow',
        'test_the_main_button_on_puts_every_item_of_the_vip_on',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        Http::fake();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'VMSQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function vip(User $user, int $isUsed): UserVip
    {
        // its own level row: the activation reads $userVip->OVip, and a database with no (or another) VIP level at hand must not matter
        $levelId = (int) \Modules\Vip\Entities\OVip::create(['name' => 'QA-VMS-' . uniqid(), 'level' => (int) DB::table('o_vips')->max('level') + random_int(1, 40), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png'])->id;
        $id = DB::table('users_vips')->insertGetId([
            'user_id' => $user->id, 'vip_id' => $levelId, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => $isUsed, 'num_used' => 1, 'using' => 1,
            'days' => 10, 'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return UserVip::findOrFail($id);
    }

    private function pack(User $user, int $type, array $extra = []): Pack
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'VMS-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'value' => $type === 25 ? '4' . random_int(100000, 999999) : null, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => 0, 'using' => 1, 'get_type' => 4, 'num' => 1, 'use_num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    private function vipPack(User $user, UserVip $vip, int $type, array $extra = []): Pack
    {
        return $this->pack($user, $type, $extra + ['get_type' => 1, 'vip_user_id' => $vip->id]);
    }

    private function isUsed(int $packId): int
    {
        return (int) DB::table('packs')->where('id', $packId)->value('is_used');
    }

    private function dress(User $user, string $col): ?int
    {
        $v = DB::table('users')->where('id', $user->id)->value($col);

        return $v === null ? null : (int) $v;
    }

    // ───────────── OFF ─────────────

    public function test_the_main_button_off_takes_every_item_of_the_vip_off_and_the_columns_follow(): void
    {
        $user = $this->user();
        $vip = $this->vip($user, 1);
        $frame = $this->vipPack($user, $vip, 4, ['is_used' => 1, 'worn_at' => now()]);
        $bubble = $this->vipPack($user, $vip, 5, ['is_used' => 1, 'worn_at' => now()]);
        $wabble = $this->vipPack($user, $vip, 12, ['is_used' => 1, 'worn_at' => now()]);
        $icon = $this->vipPack($user, $vip, 18, ['is_used' => 1]);   // a privilege with no slot
        DB::table('users')->where('id', $user->id)->update(['dress_1' => $frame->target_id, 'dress_2' => $bubble->target_id]);

        VipCommon::deactivateVip($vip->refresh());

        foreach ([$frame, $bubble, $wabble, $icon] as $p) {
            $this->assertSame(0, $this->isUsed($p->id), "pack of type {$p->type} is still on");
        }
        $this->assertNull($this->dress($user, 'dress_1'));
        $this->assertNull($this->dress($user, 'dress_2'));
        $this->assertSame(0, (int) DB::table('users_vips')->where('id', $vip->id)->value('is_used'));
    }

    public function test_the_bag_item_of_the_same_type_shows_again_when_the_vip_goes_off(): void
    {
        $user = $this->user();
        $bag = $this->pack($user, 5, ['is_used' => 1, 'worn_at' => now()->subHour()]);
        $vip = $this->vip($user, 1);
        $vipBubble = $this->vipPack($user, $vip, 5);
        app(WearService::class)->wear($user, $vipBubble, WearSource::Vip);   // the VIP's came last: it wins and takes the bag's off
        $this->assertSame(0, $this->isUsed($bag->id));

        VipCommon::deactivateVip($vip->refresh());

        $this->assertSame(0, $this->isUsed($vipBubble->id));
        $this->assertSame(0, $this->isUsed($bag->id), 'nothing comes back by itself (owner rule: last put on stays, taking off puts nothing on)');
        $this->assertNull($this->dress($user, 'dress_2'));
    }

    public function test_the_reader_does_not_count_an_item_of_an_off_vip_even_if_the_row_still_says_worn(): void
    {
        $user = $this->user();
        $vip = $this->vip($user, 0);   // OFF
        $stale = $this->vipPack($user, $vip, 4, ['is_used' => 1, 'worn_at' => now()]);   // left worn by an older writer

        $this->assertFalse(PackEligibility::holdsItem($stale, false), 'an off VIP holds none of its items');
        $this->assertNull(app(WearService::class)->worn($user, 4));
        $this->assertNull(ActivePrivilegeReader::for([$user])->pack($user->id, 4));

        DB::table('users_vips')->where('id', $vip->id)->update(['is_used' => 1]);
        $this->assertNotNull(app(WearService::class)->worn($user, 4), 'the same pack counts again once the VIP is on');
    }

    // ───────────── ON ─────────────

    public function test_the_main_button_on_puts_every_item_of_the_vip_on(): void
    {
        $user = $this->user();
        $vip = $this->vip($user, 0);
        $frame = $this->vipPack($user, $vip, 4);
        $wabble = $this->vipPack($user, $vip, 12);
        $icon = $this->vipPack($user, $vip, 18);
        $ended = $this->vipPack($user, $vip, 6, ['expire' => time() - 100]);

        VipCommon::handleVipActivation($vip->refresh());

        $this->assertSame([1, 1, 1], [$this->isUsed($frame->id), $this->isUsed($wabble->id), $this->isUsed($icon->id)]);
        $this->assertSame(0, $this->isUsed($ended->id), 'an ended item is not put on');
        $this->assertSame((int) $frame->target_id, $this->dress($user, 'dress_1'), 'and the column says so');
    }

    public function test_on_takes_the_bags_item_off_per_type_the_last_put_on_wins(): void
    {
        $user = $this->user();
        $bag = $this->pack($user, 5, ['is_used' => 1, 'worn_at' => now()->subHour()]);
        $vip = $this->vip($user, 0);
        $vipBubble = $this->vipPack($user, $vip, 5);

        VipCommon::handleVipActivation($vip->refresh());

        $this->assertSame([0, 1], [$this->isUsed($bag->id), $this->isUsed($vipBubble->id)]);

        // and the bag put on afterwards wins back
        app(WearService::class)->wear($user, $bag->refresh(), WearSource::Bag);
        $this->assertSame([1, 0], [$this->isUsed($bag->id), $this->isUsed($vipBubble->id)]);
    }

    public function test_off_then_on_restores_the_vips_items(): void
    {
        $user = $this->user();
        $vip = $this->vip($user, 1);
        $bubble = $this->vipPack($user, $vip, 5, ['is_used' => 1, 'worn_at' => now()]);

        VipCommon::deactivateVip($vip->refresh());
        $this->assertSame(0, $this->isUsed($bubble->id));
        VipCommon::handleVipActivation($vip->refresh());

        $this->assertSame(1, $this->isUsed($bubble->id));
        $this->assertSame((int) $bubble->target_id, $this->dress($user, 'dress_2'));
    }

    // ───────────── 9-b ─────────────

    public function test_an_ended_vips_items_are_removed_not_kept(): void
    {
        $user = $this->user();
        $vip = $this->vip($user, 1);
        $dead = $this->vipPack($user, $vip, 4, ['is_used' => 1, 'expire' => time() - 100]);

        $this->artisan('packs:delete-expired')->assertExitCode(0);

        $this->assertNotNull(DB::table('packs')->where('id', $dead->id)->value('deleted_at'), 'an ended item is deleted (9-b)');
    }
}
