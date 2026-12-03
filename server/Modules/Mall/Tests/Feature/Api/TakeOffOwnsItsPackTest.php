<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#608 (IDOR). POST user_info/takeOff (and takeOffV2, since removed) switched a pack off with
 * findOrFail($id) on ANY pack: user A took off user B's frame, bubble or intro by its id. And takeOff accepted slot
 * 28, the profile frame the app's bag tab sends, which has no dress column: there it must switch the pack off and
 * clear nothing. The pack is now looked up with the caller's id (404 when it is not theirs, nothing changed, the
 * caller's own slot untouched), a slot outside 1..4 (and 28 on takeOff) is a 422, and the dress_28 write never
 * happens (an earlier version of this comment called it a SQL error: the real hazard was the missing ownership
 * check, and 422-ing 28 broke the app's profile-frame tab).
 */
class TakeOffOwnsItsPackTest extends TestCase
{
    use DatabaseTransactions;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId($attrs + [
            'name' => 'i608-u' . ++$this->seq, 'uid' => random_int(10000000, 99999999) . $this->seq, 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function wornPack(User $owner, int $type = 5): array
    {
        $wareId = DB::table('wares')->insertGetId([
            'name' => 'i608-w' . ++$this->seq, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packId = DB::table('packs')->insertGetId([
            'user_id' => $owner->id, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$packId, $wareId];
    }

    private function isUsed(int $packId): int
    {
        return (int) DB::table('packs')->where('id', $packId)->value('is_used');
    }

    private function callAs(User $actor, string $url, array $data)
    {
        $this->app['auth']->forgetGuards();

        // a real token: CheckLatestToken refuses the transient one actingAs() installs
        $token = $actor->createToken('i608')->plainTextToken;

        return $this->withHeader('Authorization', 'Bearer ' . $token)->postJson($url, $data);
    }

    public static function endpoints(): array
    {
        return ['takeOff' => ['/api/user_info/takeOff']];
    }

    /** @dataProvider endpoints */
    public function test_a_user_cannot_take_off_another_users_pack(string $url): void
    {
        $victim = $this->user();
        [$packId, $wareId] = $this->wornPack($victim);
        $victim->forceFill(['dress_2' => $wareId])->save();
        $attacker = $this->user(['dress_2' => 777]);

        $response = $this->callAs($attacker, $url, ['type' => 2, 'item_id' => $packId]);

        $this->assertSame(404, $response->getStatusCode(), $url);
        $this->assertSame(1, $this->isUsed($packId), 'the victim\'s pack was switched off');
        $this->assertSame($wareId, (int) DB::table('users')->where('id', $victim->id)->value('dress_2'));
        $this->assertSame(777, (int) DB::table('users')->where('id', $attacker->id)->value('dress_2'), 'a refused request still cleared the caller\'s own slot');
    }

    /** @dataProvider endpoints */
    public function test_a_user_can_take_off_their_own_pack_and_the_slot_is_cleared(string $url): void
    {
        $user = $this->user();
        [$packId, $wareId] = $this->wornPack($user);
        $user->forceFill(['dress_2' => $wareId])->save();

        $response = $this->callAs($user, $url, ['type' => 2, 'item_id' => $packId]);

        $this->assertLessThan(400, $response->getStatusCode(), $url . ' ' . $response->getContent());
        $this->assertSame(0, $this->isUsed($packId));
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('dress_2'));
    }

    /** @dataProvider endpoints */
    public function test_taking_off_a_slot_without_a_pack_id_still_clears_the_slot(string $url): void
    {
        $user = $this->user(['dress_1' => 5]);

        $response = $this->callAs($user, $url, ['type' => 1]);

        $this->assertLessThan(400, $response->getStatusCode(), $url);
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('dress_1'));
    }

    public static function badSlots(): array
    {
        $out = [];
        foreach (['/api/user_info/takeOff'] as $url) {
            foreach (['zero' => 0, 'five' => 5, 'twenty-seven' => 27, 'negative' => -1, 'text' => 'abc', 'array' => [1]] as $name => $slot) {
                $out["{$url} {$name}"] = [$url, $slot];
            }
        }

        return $out;
    }

    /** @dataProvider badSlots */
    public function test_a_slot_outside_one_to_four_is_a_422_and_changes_nothing(string $url, $slot): void
    {
        $user = $this->user(['dress_1' => 5, 'dress_2' => 6]);
        [$packId] = $this->wornPack($user);

        $response = $this->callAs($user, $url, ['type' => $slot, 'item_id' => $packId]);

        $this->assertSame(422, $response->getStatusCode(), json_encode($slot));
        $this->assertSame(1, $this->isUsed($packId));
        $row = DB::table('users')->where('id', $user->id)->first(['dress_1', 'dress_2']);
        $this->assertSame([5, 6], [(int) $row->dress_1, (int) $row->dress_2]);
    }

    public function test_a_missing_or_malformed_pack_id_is_refused(): void
    {
        $user = $this->user(['dress_1' => 5]);

        $this->assertSame(404, $this->callAs($user, '/api/user_info/takeOff', ['type' => 1, 'item_id' => 999999999])->getStatusCode());
        $this->assertSame(422, $this->callAs($user, '/api/user_info/takeOff', ['type' => 1, 'item_id' => ['x']])->getStatusCode());
        $this->assertSame(5, (int) DB::table('users')->where('id', $user->id)->value('dress_1'), 'a refused request cleared the slot');
    }

    // ---- slot 28, the profile frame (the bag's profile-frame tab sends type=28)

    public function test_slot_28_takes_off_the_users_own_profile_frame_and_clears_no_dress_column(): void
    {
        $user = $this->user(['dress_1' => 11, 'dress_2' => 12, 'dress_3' => 13]);
        [$packId] = $this->wornPack($user, 28);

        $response = $this->callAs($user, '/api/user_info/takeOff', ['type' => 28, 'item_id' => $packId]);

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(0, $this->isUsed($packId), 'the profile frame stayed on');
        $row = DB::table('users')->where('id', $user->id)->first(['dress_1', 'dress_2', 'dress_3']);
        $this->assertSame([11, 12, 13], [(int) $row->dress_1, (int) $row->dress_2, (int) $row->dress_3], 'taking off the profile frame cleared a dress slot');
    }

    public function test_slot_28_on_another_users_pack_is_a_404_and_changes_nothing(): void
    {
        $victim = $this->user();
        [$packId] = $this->wornPack($victim, 28);
        $attacker = $this->user(['dress_1' => 5]);

        $response = $this->callAs($attacker, '/api/user_info/takeOff', ['type' => 28, 'item_id' => $packId]);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(1, $this->isUsed($packId));
        $this->assertSame(5, (int) DB::table('users')->where('id', $attacker->id)->value('dress_1'));
    }

    public function test_slot_28_needs_a_pack_id_and_cannot_switch_off_a_pack_of_another_type(): void
    {
        $user = $this->user();
        [$bubble] = $this->wornPack($user, 5);

        $this->assertSame(422, $this->callAs($user, '/api/user_info/takeOff', ['type' => 28])->getStatusCode());
        $this->assertSame(404, $this->callAs($user, '/api/user_info/takeOff', ['type' => 28, 'item_id' => $bubble])->getStatusCode(), 'slot 28 switched off a bubble');
        $this->assertSame(1, $this->isUsed($bubble));
    }

}
