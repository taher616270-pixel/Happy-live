<?php

namespace Modules\Vip\Tests\Feature\WithStore\Api;

use Modules\Mall\Models\Pack;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#580. The profile frame a user wears is a `packs` row of
 * ware type 28 (an admin dedicate or a purchase), but `profile_frame` / `profile_frame_id`
 * in the user resources were read from the VIP level's own frame only: a user with no VIP
 * got `{}` for the image next to a real frame id, and a VIP user saw the VIP frame instead
 * of the one granted to them. The worn pack wins; the VIP frame is the fallback.
 */
class ProfileFrameReadsTheWornPackTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    protected array $needsFeatures = ['Vip'];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(): User
    {
        return User::factory()->create(['is_logout' => 0]);
    }

    private function frameWare(string $img, array $x = []): int
    {
        return (int) DB::table('wares')->insertGetId($x + [
            'name' => 'i580 frame ' . uniqid(), 'type' => 28, 'get_type' => 4, 'price' => 1, 'expire' => 30,
            'img2' => $img, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function wear(User $user, int $wareId): void
    {
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 28, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 5,
            'is_read' => 1, 'is_used' => 1, 'using' => 1, 'expire' => time() + 86400 * 5,
            'receive_type' => 'wares-dash-dedicate', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a VIP level whose own profile frame (get_type 1, type 28) is `$img` */
    private function giveVipWithFrame(User $user, string $img): int
    {
        $level = random_int(100, 120);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'i580', 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $wareId = $this->frameWare($img, ['get_type' => 1, 'level' => $level]);
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $wareId;
    }

    public function test_a_user_without_vip_gets_the_frame_they_wear(): void
    {
        $user = $this->user();
        $ware = $this->frameWare('qa/granted-frame.png');
        $this->wear($user, $ware);

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertSame($ware, (int) $fresh->profile_frame_id);
        $this->assertSame('qa/granted-frame.png', $fresh->profile_frame);
    }

    public function test_the_worn_pack_wins_over_the_vip_levels_frame(): void
    {
        $user = $this->user();
        $this->giveVipWithFrame($user, 'qa/vip-frame.png');
        $granted = $this->frameWare('qa/granted-frame.png');
        $this->wear($user, $granted);

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertSame($granted, (int) $fresh->profile_frame_id);
        $this->assertSame('qa/granted-frame.png', $fresh->profile_frame);
    }

    public function test_a_vip_user_with_no_worn_frame_still_gets_the_vip_frame(): void
    {
        $user = $this->user();
        $vipFrame = $this->giveVipWithFrame($user, 'qa/vip-frame.png');

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertSame($vipFrame, (int) $fresh->profile_frame_id);
        $this->assertSame('qa/vip-frame.png', $fresh->profile_frame);
    }

    public function test_an_expired_pack_falls_back_to_the_vip_frame(): void
    {
        $user = $this->user();
        $vipFrame = $this->giveVipWithFrame($user, 'qa/vip-frame.png');
        $this->wear($user, $this->frameWare('qa/expired.png'));
        Pack::query()->where('user_id', $user->id)->update(['expire' => time() - 100]);

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertSame($vipFrame, (int) $fresh->profile_frame_id);
        $this->assertSame('qa/vip-frame.png', $fresh->profile_frame);
    }

    public function test_both_accessors_read_the_packs_once(): void
    {
        $user = $this->user();
        $this->wear($user, $this->frameWare('qa/granted-frame.png'));
        $fresh = User::find($user->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $fresh->profile_frame;
        $fresh->profile_frame_id;
        $packQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '`packs`'))->count();
        DB::disableQueryLog();

        $this->assertSame(1, $packQueries, 'profile_frame and profile_frame_id each read the packs');
    }

    public function test_a_pack_that_is_not_worn_is_not_the_frame(): void
    {
        $user = $this->user();
        $ware = $this->frameWare('qa/unworn.png');
        $this->wear($user, $ware);
        Pack::query()->where('user_id', $user->id)->update(['is_used' => 0, 'using' => 0]);

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertNotSame('qa/unworn.png', $fresh->profile_frame);
    }

    public function test_the_v2_user_resource_serializes_the_same_frame(): void
    {
        $user = $this->user();
        $ware = $this->frameWare('qa/granted-frame.png');
        $this->wear($user, $ware);

        $fresh = User::with('packs.ware')->find($user->id);
        $json = (new \App\Http\Resources\Api\V2\UserResource($fresh))->toArray(request());

        $this->assertSame('qa/granted-frame.png', $json['profile_frame']);
        $this->assertSame($ware, (int) $json['profile_frame_id']);
    }

    // ----------------------------------------------------------------- #587

    private function wearAt(User $user, int $wareId, string $updatedAt): int
    {
        return (int) DB::table('packs')->insertGetId([
            'user_id' => $user->id, 'type' => 28, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 5,
            'is_read' => 1, 'is_used' => 1, 'using' => 1, 'expire' => time() + 86400 * 5,
            'receive_type' => 'wares-dash-dedicate', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => $updatedAt,
        ]);
    }

    /** @return array<string, array{0: bool}> eager (packs loaded) and lazy (a query) must agree */
    public static function loadModes(): array
    {
        return ['packs loaded' => [true], 'packs queried' => [false]];
    }

    /** @dataProvider loadModes */
    public function test_two_worn_frames_the_one_worn_last_wins_whatever_the_ids(bool $eager): void
    {
        $user = $this->user();
        $recent = $this->frameWare('qa/recent.png');
        $old = $this->frameWare('qa/old.png');
        // the recently worn pack has the HIGHER id: the lowest-id row (what the code used to take) is the wrong one
        $this->wearAt($user, $old, '2026-06-01 00:00:00');
        $this->wearAt($user, $recent, '2026-06-02 00:00:00');

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);

        $this->assertSame('qa/recent.png', $fresh->profile_frame);
        $this->assertSame($recent, (int) $fresh->profile_frame_id);
    }

    /** @dataProvider loadModes */
    public function test_two_frames_worn_at_the_same_moment_the_newer_pack_wins(bool $eager): void
    {
        $user = $this->user();
        $first = $this->frameWare('qa/first.png');
        $second = $this->frameWare('qa/second.png');
        $this->wearAt($user, $first, '2026-06-01 00:00:00');
        $this->wearAt($user, $second, '2026-06-01 00:00:00');

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);

        $this->assertSame('qa/second.png', $fresh->profile_frame);
    }

    public function test_the_same_rule_holds_for_every_ware_type_read_through_get_ware(): void
    {
        $user = $this->user();
        $recent = $this->frameWare('qa/recent.png');
        $old = $this->frameWare('qa/old.png');
        $this->wearAt($user, $old, '2026-06-01 00:00:00');
        $this->wearAt($user, $recent, '2026-06-02 00:00:00');

        $this->assertSame($recent, \Modules\Mall\Support\UserPackHelper::getWare(User::find($user->id), 28)->id);
        $this->assertSame($recent, \Modules\Mall\Support\UserPackHelper::getWare(User::with('packs')->find($user->id), 28)->id);
    }

    /** @dataProvider loadModes */
    public function test_a_worn_frame_without_a_picture_falls_back_to_the_vip_frame_and_its_id(bool $eager): void
    {
        $user = $this->user();
        $vipFrame = $this->giveVipWithFrame($user, 'qa/vip-frame.png');
        $pictureless = $this->frameWare('x', ['img2' => null]);
        $this->wear($user, $pictureless);

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);

        $this->assertSame('qa/vip-frame.png', $fresh->profile_frame);
        $this->assertSame($vipFrame, (int) $fresh->profile_frame_id);
    }

    public function test_a_pictureless_worn_frame_without_vip_is_no_frame_at_all(): void
    {
        $user = $this->user();
        $this->wear($user, $this->frameWare('x', ['img2' => '']));

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertNull($fresh->profile_frame);
        $this->assertNull($fresh->profile_frame_id);
    }

    public function test_no_vip_and_no_pack_is_null_in_the_json_never_an_empty_object(): void
    {
        $user = $this->user();
        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertNull($fresh->profile_frame);
        $this->assertNull($fresh->profile_frame_id);
        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $fresh, ['type' => 28, 'item' => 'img2', 'isLatest' => true]));
        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', (int) $user->id, ['type' => 28, 'item' => 'img2', 'isLatest' => true]));
        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', 99999999999, ['type' => 28, 'item' => 'img2', 'isLatest' => true]));

        $json = json_encode(['profile_frame' => $fresh->profile_frame, 'profile_frame_id' => $fresh->profile_frame_id]);
        $this->assertSame('{"profile_frame":null,"profile_frame_id":null}', $json);
    }

    public function test_a_vip_without_a_frame_ware_is_null_too_not_an_empty_string(): void
    {
        $user = $this->user();
        $level = random_int(121, 140);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'i587', 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertNull(User::find($user->id)->profile_frame);
    }

    // ------------------------------------------- #587 review: one payload, one pack per type

    private function wearType(User $user, int $type, string $img, string $updatedAt): int
    {
        $wareId = (int) DB::table('wares')->insertGetId([
            'name' => 'i587 ' . uniqid(), 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30,
            'img1' => $img, 'img2' => $img, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 5,
            'is_read' => 1, 'is_used' => 1, 'using' => 1, 'expire' => time() + 86400 * 5,
            'receive_type' => 'wares-dash-dedicate', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => $updatedAt,
        ]);

        return $wareId;
    }

    /** @dataProvider loadModes */
    public function test_my_data_wabble_and_wabble_id_come_from_the_same_pack_when_two_are_worn(bool $eager): void
    {
        $user = $this->user();
        $this->wearType($user, 12, 'qa/old-wabble.png', '2026-06-01 00:00:00');
        $recent = $this->wearType($user, 12, 'qa/recent-wabble.png', '2026-06-02 00:00:00');

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);
        $json = (new \App\Http\Resources\Api\V1\MyDataResource($fresh))->response()->getData(true);
        $data = $json['data'] ?? $json;

        $this->assertSame($recent, (int) $data['wabble_id']);
        $this->assertSame($recent, (int) $data['wabble']['id'], 'wabble and wabble_id read two different packs');
    }

    /** @dataProvider loadModes */
    public function test_the_intro_getters_agree_on_the_pack_worn_last(bool $eager): void
    {
        $user = $this->user();
        $this->wearType($user, 6, 'qa/old-intro.png', '2026-06-01 00:00:00');
        $recent = $this->wearType($user, 6, 'qa/recent-intro.png', '2026-06-02 00:00:00');

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);

        $this->assertSame((string) $recent, \Modules\Mall\Support\UserPackHelper::getIntroId($fresh));
        $this->assertSame($recent, \Modules\Mall\Support\UserPackHelper::getWare($fresh, 6)->id);
    }

    /** @dataProvider loadModes */
    public function test_v1_profile_frame_and_its_id_come_from_the_same_pack_when_two_are_worn(bool $eager): void
    {
        $user = $this->user();
        $old = $this->frameWare('qa/old.png');
        $recent = $this->frameWare('qa/recent.png');
        $this->wearAt($user, $old, '2026-06-01 00:00:00');
        $this->wearAt($user, $recent, '2026-06-02 00:00:00');

        $fresh = $eager ? User::with('packs.ware')->find($user->id) : User::find($user->id);

        $this->assertSame($recent, $fresh->getProfileFrame()->id);
        $this->assertSame('qa/recent.png', $fresh->profile_frame);
        $this->assertSame($recent, (int) $fresh->profile_frame_id);
    }

    public function test_a_ware_whose_picture_is_the_string_NULL_falls_back_to_the_vip_frame(): void
    {
        $user = $this->user();
        $vipFrame = $this->giveVipWithFrame($user, 'qa/vip-frame.png');
        $this->wear($user, $this->frameWare('NULL'));

        $fresh = User::with('packs.ware')->find($user->id);

        $this->assertSame('qa/vip-frame.png', $fresh->profile_frame);
        $this->assertSame($vipFrame, (int) $fresh->profile_frame_id);
    }

    public function test_a_vip_frame_ware_with_an_empty_string_picture_is_null_not_an_empty_string(): void
    {
        $user = $this->user();
        $this->giveVipWithFrame($user, '');

        $this->assertNull(\App\Support\FeatureCalls::call('vip.card', null, 'wareV2', User::find($user->id), ['type' => 28, 'item' => 'img2', 'isLatest' => true]));
        $this->assertNull(User::find($user->id)->profile_frame);
    }
}
