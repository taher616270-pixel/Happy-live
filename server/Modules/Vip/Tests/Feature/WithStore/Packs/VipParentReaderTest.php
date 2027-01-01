<?php

namespace Modules\Vip\Tests\Feature\WithStore\Packs;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Packs\ActivePrivilegeReader;
use Modules\Mall\Services\Wear\WearService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#607 (Mariam, items 1 and 5-a): a pack that came with a VIP is held only while that
 * VIP is. The reader, WearService::worn and the sweep must all say the same thing, and the bag's is_dress comes
 * from the reader, not from the users.dress_N cache.
 */
class VipParentReaderTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;

    private int $seq = 0;

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'i607-v' . ++$this->seq, 'uid' => random_int(10000000, 99999999) . $this->seq, 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::withoutProfileAppends()->findOrFail($id);
    }

    private function ware(int $type): int
    {
        return DB::table('wares')->insertGetId([
            'name' => 'i607-vw' . ++$this->seq, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type,
            'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => 's.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(User $user, int $type, array $attrs = []): int
    {
        return DB::table('packs')->insertGetId($attrs + [
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => $this->ware($type), 'num' => 1, 'days' => 30,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $vip overrides for the parent users_vips row; 'none' => true means a dangling id */
    private function vipPack(User $user, int $type, array $vip = [], array $pack = []): int
    {
        $vipId = DB::table('users_vips')->insertGetId($vip + [
            'user_id' => $user->id, 'vip_id' => 1, 'expire' => time() + 86400 * 20, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->pack($user, $type, $pack + ['get_type' => 1, 'vip_user_id' => $vipId]);
    }

    private function queries(callable $run): int
    {
        $run();   // once uncounted: a cold feature-switch read (app_features) is not a query of the reader
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $run();

        return $count;
    }

    /** @return array<string, array{0: array<string,mixed>, 1: bool}> */
    public static function parents(): array
    {
        return [
            'valid parent' => [[], true],
            'valid parent with no end (expire 0)' => [['expire' => 0], true],
            'soft-deleted parent' => [['deleted_at' => '2026-01-01 00:00:00'], false],
            'expired parent' => [['expire' => 1000], false],
        ];
    }

    /** @dataProvider parents */
    public function test_a_vip_pack_is_shown_only_while_its_vip_is_on_and_the_two_readers_agree(array $vip, bool $shown): void
    {
        $user = $this->user();
        $packId = $this->vipPack($user, 5, $vip, ['expire' => 0]);

        $fromReader = ActivePrivilegeReader::for([$user])->pack($user->id, 5);
        $fromWear = app(WearService::class)->worn($user, 5);

        $this->assertSame($shown, $fromReader !== null, 'the reader and the VIP parent disagree');
        $this->assertSame($shown, $fromWear !== null);
        $this->assertSame($fromReader?->id, $fromWear?->id, 'the reader and WearService::worn answered differently');
        if ($shown) {
            $this->assertSame($packId, $fromReader->id);
        }
    }

    public function test_a_vip_pack_whose_parent_row_does_not_exist_is_not_shown(): void
    {
        $user = $this->user();
        $this->pack($user, 5, ['get_type' => 1, 'vip_user_id' => 987654321]);

        $this->assertNull(ActivePrivilegeReader::for([$user])->pack($user->id, 5));
        $this->assertNull(app(WearService::class)->worn($user, 5));
    }

    public function test_another_users_vip_does_not_keep_the_pack_alive(): void
    {
        $owner = $this->user();
        $thief = $this->user();
        $ownerPack = $this->vipPack($owner, 5);
        $vipOfOwner = (int) DB::table('packs')->where('id', $ownerPack)->value('vip_user_id');
        $this->pack($thief, 5, ['get_type' => 1, 'vip_user_id' => $vipOfOwner]);

        $found = ActivePrivilegeReader::for([$owner, $thief]);

        $this->assertNotNull($found->pack($owner->id, 5));
        $this->assertNull($found->pack($thief->id, 5), "a VIP of someone else held this user's pack");
    }

    public function test_when_the_vip_pack_ends_the_next_worn_pack_wins(): void
    {
        $user = $this->user();
        $plain = $this->pack($user, 5, ['updated_at' => now()->subDay()]);
        $this->vipPack($user, 5, ['deleted_at' => now()], ['updated_at' => now()]);

        $this->assertSame($plain, ActivePrivilegeReader::for([$user])->pack($user->id, 5)->id);
    }

    public function test_the_vip_check_is_one_query_for_the_crowd_and_none_without_vip_packs(): void
    {
        $crowd = [];
        for ($i = 0; $i < 10; $i++) {
            $u = $this->user();
            $this->vipPack($u, 5);
            $this->pack($u, 4);
            $crowd[] = $u;
        }
        $plainUser = $this->user();
        $this->pack($plainUser, 4);

        $this->assertSame(3, $this->queries(fn () => ActivePrivilegeReader::for($crowd)), 'packs + wares + ONE vip query');
        $this->assertSame(3, $this->queries(fn () => ActivePrivilegeReader::for([$crowd[0]])));
        $this->assertSame(2, $this->queries(fn () => ActivePrivilegeReader::for([$plainUser])), 'no VIP pack, no VIP query');
    }

    public function test_the_sweep_clears_dress_when_the_vip_parent_is_gone(): void
    {
        $gone = $this->user();
        $live = $this->user();
        $goneWare = null;
        $goneId = $this->vipPack($gone, 5, ['deleted_at' => now()]);
        $liveId = $this->vipPack($live, 5);
        DB::table('users')->where('id', $gone->id)->update(['dress_2' => DB::table('packs')->where('id', $goneId)->value('target_id')]);
        DB::table('users')->where('id', $live->id)->update(['dress_2' => DB::table('packs')->where('id', $liveId)->value('target_id')]);

        $this->artisan('wear:reconcile --apply --only-expired --type=5')->assertExitCode(0);

        $this->assertNull(DB::table('users')->where('id', $gone->id)->value('dress_2'), 'the sweep was blind to the VIP parent');
        $this->assertSame((int) DB::table('packs')->where('id', $liveId)->value('target_id'), (int) DB::table('users')->where('id', $live->id)->value('dress_2'), 'the sweep touched a user whose VIP is on');
    }

    public function test_is_dress_follows_the_reader_not_the_dress_column(): void
    {
        $user = $this->user(); // dress_2 stays NULL
        $worn = $this->pack($user, 5);
        $off = $this->pack($user, 5, ['is_used' => 0, 'updated_at' => now()->addMinute()]);

        $packs = Pack::query()->whereIn('id', [$worn, $off])->with('user')->get()->keyBy('id');

        $this->assertSame(1, $packs[$worn]->is_dress, 'is_used=1 with dress_2 NULL read as not worn');
        $this->assertSame(0, $packs[$off]->is_dress);
    }

    public function test_is_dress_is_false_for_a_vip_pack_whose_vip_is_gone_and_costs_no_query_per_pack(): void
    {
        $user = $this->user();
        $gone = $this->vipPack($user, 5, ['deleted_at' => now()]);
        $others = [];
        for ($i = 0; $i < 6; $i++) {
            $others[] = $this->pack($user, 4, ['is_used' => 0]);
        }

        $packs = Pack::query()->whereIn('id', array_merge([$gone], $others))->with('user')->get();
        $count = $this->queries(fn () => $packs->each(fn (Pack $p) => $p->is_dress));

        $this->assertSame(0, $packs->firstWhere('id', $gone)->is_dress);
        $this->assertLessThanOrEqual(3, $count, 'is_dress queries once per pack (reader: packs, wares, vips, once for the shared user)');
    }
}
