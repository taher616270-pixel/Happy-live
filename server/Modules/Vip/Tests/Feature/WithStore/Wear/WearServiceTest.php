<?php

namespace Modules\Vip\Tests\Feature\WithStore\Wear;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Wear\WearException;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * #607: one writer of what a user wears. Each test builds the broken shape the old writers left
 * (a pack in use with the column elsewhere, two packs in use, a column pointing at something ended)
 * and asks the writer to put it right; none of them does the thing it checks.
 */
class WearServiceTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    use DatabaseTransactions;

    private WearService $wear;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->wear = new WearService();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'WEARQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type): int
    {
        return DB::table('wares')->insertGetId(['name' => 'WEARQA-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pack(User $user, int $type, array $extra = []): Pack
    {
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $type, 'target_id' => $this->ware($type), 'is_used' => 0, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    /** A VIP pack needs its parent: a users_vips row that is on (the old checks never looked at it). */
    private function vipPack(User $user, int $type, array $extra = [], array $vip = []): Pack
    {
        $vipId = DB::table('users_vips')->insertGetId($vip + [
            'user_id' => $user->id, 'vip_id' => 1, 'expire' => time() + 86400 * 20, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->pack($user, $type, $extra + ['get_type' => 1, 'vip_user_id' => $vipId]);
    }

    private function dress(User $user, string $column): ?int
    {
        $v = DB::table('users')->where('id', $user->id)->value($column);

        return $v === null ? null : (int) $v;
    }

    /** @return list<int> */
    private function used(User $user, int $type): array
    {
        return Pack::query()->where('user_id', $user->id)->where('type', $type)->where('is_used', 1)->orderBy('id')->pluck('id')->all();
    }

    public function test_the_last_thing_put_on_wins_in_both_directions(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $bag = $this->pack($user, 5);
        $vip = $this->vipPack($user, 5);

        $this->wear->wear($user, $vip, WearSource::Vip);
        $this->assertSame([$vip->id], $this->used($user, 5));

        $this->wear->wear($user->fresh(), $bag, WearSource::Bag);          // the bag takes the VIP's off
        $this->assertSame([$bag->id], $this->used($user, 5));
        $this->assertSame((int) $bag->target_id, $this->dress($user, 'dress_2'));

        $this->wear->wear($user->fresh(), $vip->fresh(), WearSource::Vip); // back in the VIP center: the bag's stops
        $this->assertSame([$vip->id], $this->used($user, 5));
        $this->assertSame((int) $vip->target_id, $this->dress($user, 'dress_2'));
    }

    /** @return array<string, array{0: string}> */
    public static function refusals(): array
    {
        return ["another user's pack" => ['other'], 'an ended pack' => ['ended'], 'a type nobody wears' => ['unwearable']];
    }

    public function test_unwear_takes_it_off_and_clears_the_column_and_puts_nothing_back(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $bag = $this->pack($user, 5);
        $vip = $this->vipPack($user, 5, ['is_used' => 0]);
        $this->wear->wear($user, $bag, WearSource::Bag);

        $this->wear->unwear($user->fresh(), $bag->fresh(), WearSource::Bag);

        $this->assertSame([], $this->used($user, 5), "the VIP's does not come back by itself");
        $this->assertNull($this->dress($user, 'dress_2'));
        $this->assertSame(0, (int) $vip->fresh()->is_used);
    }

    public function test_unwear_is_a_no_op_unless_the_pack_is_the_one_worn(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $worn = $this->pack($user, 5);
        $notWorn = $this->pack($user, 5);
        $this->wear->wear($user, $worn, WearSource::Bag);

        $this->wear->unwear($user->fresh(), $notWorn, WearSource::Bag);       // a stale tap on another pack
        $this->assertSame([$worn->id], $this->used($user, 5));

        $stranger = $this->user();
        $this->wear->unwear($stranger, $worn, WearSource::Bag);               // somebody else's pack id: nothing moves
        $this->assertSame([$worn->id], $this->used($user, 5));
        $this->assertSame((int) $worn->target_id, $this->dress($user, 'dress_2'));

        $this->wear->unwear($user->fresh(), $worn, WearSource::Bag);
        $this->assertSame([], $this->used($user, 5));
        $this->assertNull($this->dress($user, 'dress_2'));
    }

    public function test_wear_writes_worn_at_and_it_decides_between_two_worn_packs(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $a = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => now()->subDay()]);
        $b = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => now()->subDay()]);
        DB::table('packs')->where('id', $a->id)->update(['worn_at' => now()->subMinute()]);   // worn last, although the lower id

        $this->assertSame($a->id, $this->wear->worn($user, 5)->id, 'worn_at beats the id');

        $this->wear->wear($user, $b, WearSource::Bag);
        $this->assertNotNull(DB::table('packs')->where('id', $b->id)->value('worn_at'));
        $this->assertSame([$b->id], $this->used($user, 5));
    }

    public function test_refresh_fills_worn_at_for_an_old_pack_without_moving_updated_at(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $old = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => '2026-01-01 10:00:00']);

        $this->wear->refresh($user, 5);

        $row = DB::table('packs')->where('id', $old->id)->first();
        $this->assertSame('2026-01-01 10:00:00', substr((string) $row->worn_at, 0, 19));
        $this->assertSame('2026-01-01 10:00:00', (string) $row->updated_at);
    }

    public function test_an_ended_pack_can_still_be_taken_off(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $pack = $this->pack($user, 4);
        $this->wear->wear($user, $pack, WearSource::Bag);
        Pack::query()->where('id', $pack->id)->update(['expire' => time() - 60]);

        $this->wear->unwear($user->fresh(), $pack->fresh(), WearSource::Bag);

        $this->assertSame([], $this->used($user, 4));
        $this->assertNull($this->dress($user, 'dress_1'));
    }

    public function test_a_vip_pack_whose_vip_ended_or_was_deleted_is_not_worn(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $vip = $this->vipPack($user, 5, ['is_used' => 1], ['expire' => time() - 10]);
        $this->assertNull($this->wear->worn($user, 5), 'the parent is over');

        try {
            $this->wear->wear($user, $vip, WearSource::Vip);
            $this->fail('a VIP pack of a finished VIP cannot be worn');
        } catch (WearException) {
        }

        $live = $this->vipPack($user, 5, ['is_used' => 1]);
        $this->assertSame($live->id, $this->wear->worn($user, 5)->id);
        DB::table('users_vips')->where('id', $live->vip_user_id)->update(['deleted_at' => now()]);
        $this->assertNull($this->wear->worn($user, 5), 'a deleted parent ends it too');
    }

    public function test_a_deleted_pack_is_not_worn(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $pack = $this->pack($user, 4, ['is_used' => 1]);
        Pack::query()->where('id', $pack->id)->delete();   // soft delete

        $this->assertNull($this->wear->worn($user, 4));
    }

    public function test_an_unopened_pack_is_worn_by_the_user_but_never_opened_by_refresh(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $unopened = $this->pack($user, 6, ['using' => 0, 'expire' => null, 'days' => 5, 'is_used' => 1]);   // what an old grant left

        $this->assertNull($this->wear->worn($user, 6), 'not worn: its clock was never started');
        $this->wear->refresh($user, 6);

        $fresh = $unopened->fresh();
        $this->assertNull($fresh->expire, 'refresh does not start a clock');
        $this->assertSame(0, (int) $fresh->using);
        $this->assertSame(1, (int) $fresh->is_used, 'and does not touch a pack it has no business with');
    }

    public function test_refresh_after_a_vip_ended_clears_the_column(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $vip = $this->vipPack($user, 5);
        $this->wear->wear($user, $vip, WearSource::Vip);
        // VipCommon::deactivateVip used to do only this much
        Pack::query()->where('id', $vip->id)->update(['is_used' => 0]);
        $this->assertNotNull($this->dress($user, 'dress_2'), 'the shape the old writer left');

        $this->wear->refresh($user->fresh(), 5);

        $this->assertNull($this->dress($user, 'dress_2'));
    }

    public function test_refresh_after_the_worn_pack_ended_clears_the_column(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $pack = $this->pack($user, 4);
        $this->wear->wear($user, $pack, WearSource::Bag);
        Pack::query()->where('id', $pack->id)->update(['expire' => time() - 5]);

        $this->wear->refresh($user->fresh(), 4);

        $this->assertNull($this->dress($user, 'dress_1'));
        $this->assertSame([], $this->used($user, 4));
        $this->assertNull($this->wear->worn($user, 4));
    }

    public function test_refresh_keeps_the_newest_of_several_worn_packs(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $older = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => now()->subHour()]);
        $newer = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => now()->subMinute()]);
        $highestIdButOld = $this->pack($user, 5, ['is_used' => 1, 'updated_at' => now()->subDay()]);

        $this->wear->refresh($user, 5);

        $this->assertSame([$newer->id], $this->used($user, 5), 'updated_at decides, not the id');
        $this->assertSame((int) $newer->target_id, $this->dress($user, 'dress_2'));
        $this->assertSame($newer->id, $this->wear->worn($user, 5)->id);
        $this->assertSame(0, (int) $older->fresh()->is_used + (int) $highestIdButOld->fresh()->is_used);
    }

}
