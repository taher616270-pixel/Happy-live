<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Http\Resources\Api\V1\ShortUserResource;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\TestCase;

/**
 * W5 B5: UserPayload, the one place a feature adds its part to the API user resources. The first key is the store's
 * 'worn_pack' (frame, frame_id, has_color_name, colored_name) in ShortUserResource.
 *
 * The first test is the golden of the wire: the exact JSON a user wearing a frame got before the move, with its key ORDER
 * (the part is spread in the same place). The others are the rules: the resource's own default when the key is not registered,
 * one owner per key, and a failing closure is not swallowed.
 */
class UserPayloadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        // the provider booted once for the process; put its registrations back for the tests that follow
        UserPayload::flush();
        \Modules\Mall\Providers\MallServiceProvider::registerUserPayload();
        \Modules\Achievement\Providers\AchievementServiceProvider::registerUserPayload();
        parent::tearDown();
    }

    private function shortJson(User $user): string
    {
        $fresh = User::with('packs.ware', 'profile')->find($user->id);

        return json_encode((new ShortUserResource($fresh))->toArray(Request::create('/')), JSON_UNESCAPED_SLASHES);
    }

    private function wearFrame(User $user): int
    {
        $ware = (int) DB::table('wares')->insertGetId([
            'name' => 'w5b5 frame ' . uniqid(), 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 30,
            'img1' => 'qa/frame1.png', 'img2' => 'qa/frame2.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 4, 'get_type' => 4, 'target_id' => $ware, 'num' => 1, 'days' => 5,
            'is_read' => 1, 'is_used' => 1, 'using' => 1, 'expire' => time() + 86400 * 5,
            'receive_type' => 'wares-dash-dedicate', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $ware;
    }

    public function test_the_short_user_resource_wire_is_what_it_was_with_a_worn_frame(): void
    {
        $user = User::factory()->create(['is_logout' => 0]);
        $ware = $this->wearFrame($user);

        $json = json_decode($this->shortJson($user), true);

        // the avatar under `profile` is the profile feature's part: there is none on a server where it is not installed and open
        $this->assertEqualsCanonicalizing(array_merge(['id', 'uid', 'name', 'frame', 'frame_id', 'has_color_name', 'colored_name'], \App\Support\FeatureSwitch::isOn('profile') ? ['profile'] : []), array_keys($json));
        $this->assertSame('qa/frame2.png', $json['frame']);
        $this->assertSame((string) $ware, (string) $json['frame_id']);
        $this->assertFalse($json['has_color_name']);
        $this->assertSame('', $json['colored_name']);
    }

    public function test_the_wire_of_a_user_who_wears_nothing_keeps_its_types(): void
    {
        $user = User::factory()->create(['is_logout' => 0]);

        $json = json_decode($this->shortJson($user), true);

        $this->assertSame('', $json['frame']);
        $this->assertSame('0', $json['frame_id']);
        $this->assertFalse($json['has_color_name']);
        $this->assertSame('', $json['colored_name']);
    }

    public function test_without_the_store_the_resource_answers_its_own_keys_only_not_a_failure(): void
    {
        $user = User::factory()->create(['is_logout' => 0]);
        $this->wearFrame($user);
        UserPayload::flush();

        $json = json_decode($this->shortJson($user), true);

        $this->assertSame(['id', 'uid', 'name'], array_keys($json), 'nobody registered: the base answers its own keys only, and does not fail');
    }

    public function test_the_default_belongs_to_the_caller_and_a_registered_null_is_not_a_missing_key(): void
    {
        $user = User::factory()->create();
        $res = new \stdClass();

        $this->assertNull(UserPayload::value($res, 'nothing_here', $user, null));
        $this->assertSame([], UserPayload::value($res, 'nothing_here', $user, []));

        UserPayload::register('null_part', 'x', fn () => null);
        $this->assertNull(UserPayload::value($res, 'null_part', $user, 'the default'));
    }

    public function test_the_closure_gets_the_user_the_resource_and_the_context(): void
    {
        $user = User::factory()->create();
        $res = new \stdClass();
        UserPayload::register('echo_part', 'x', fn (User $u, object $r, array $ctx) => [$u->id, $r === $res, $ctx]);

        $this->assertSame([$user->id, true, ['a' => 1]], UserPayload::value($res, 'echo_part', $user, 'd', ['a' => 1]));
    }

    public function test_a_key_has_one_owner_and_the_same_owner_may_register_again(): void
    {
        UserPayload::register('one_owner', 'store', fn () => 1);
        UserPayload::register('one_owner', 'store', fn () => 2);
        $this->assertSame(2, UserPayload::value(new \stdClass(), 'one_owner', User::factory()->create(), 0));

        $this->expectException(\LogicException::class);
        UserPayload::register('one_owner', 'vip', fn () => 3);
    }

    public function test_a_failing_closure_reaches_the_caller(): void
    {
        UserPayload::register('boom', 'x', fn () => throw new \RuntimeException('feature broke'));

        $this->expectExceptionMessage('feature broke');
        UserPayload::value(new \stdClass(), 'boom', User::factory()->create(), 'default');
    }

    public function test_a_malformed_key_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UserPayload::register('Bad Key', 'x', fn () => 1);
    }

    public function test_the_store_is_the_registered_owner_of_worn_pack(): void
    {
        $this->assertSame('mall', UserPayload::registered()['worn_pack'] ?? null);
    }

    public function test_several_features_add_keys_to_one_screen_and_none_installed_adds_nothing(): void
    {
        $user = User::factory()->create();
        $this->assertSame([], UserPayload::extras(new \stdClass(), 'screen_x', $user));

        UserPayload::extend('screen_x', 'a', fn () => ['one' => 1]);
        UserPayload::extend('screen_x', 'b', fn () => ['two' => 2]);
        UserPayload::extend('screen_x', 'a', fn () => ['one' => 11]);

        $this->assertSame(['one' => 11, 'two' => 2], UserPayload::extras(new \stdClass(), 'screen_x', $user));
        $this->assertSame([], UserPayload::extras(new \stdClass(), 'screen_y', $user));
    }

    public function test_a_counter_is_the_sum_of_the_installed_features_shares(): void
    {
        $user = User::factory()->create();
        $this->assertSame(0, UserPayload::shares('counter_x', $user));

        UserPayload::share('counter_x', 'a', fn (int $id) => $id === $user->id ? 5 : 0);
        UserPayload::share('counter_x', 'b', fn (int $id) => 7);
        UserPayload::share('counter_x', 'b', fn (int $id) => 2);

        $this->assertSame(7, UserPayload::shares('counter_x', $user));
        $this->assertSame(7, UserPayload::shares('counter_x', $user->id));
        $this->assertSame(2, UserPayload::shares('counter_x', $user->id + 1));
    }
}
