<?php

namespace Modules\Mall\Tests\Feature\Api;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/** The two routes of the store that had no test of their own: GET image-intro/{id} (public) and GET profile-frame-wares (the bag's profile-frame tab). */
class ImageIntroAndProfileFrameWaresTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresFeatures;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'ii-user' . ++$this->seq, 'uid' => random_int(10000000, 99999999) . $this->seq, 'coin_balance' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function ware(int $type, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId($extra + [
            'name' => 'ii-ware' . ++$this->seq, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4,
            'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => 'intro.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(User $owner, int $wareId, int $type, int $expire = 0): void
    {
        DB::table('packs')->insert([
            'user_id' => $owner->id, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => $expire, 'is_used' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_image_intro_lists_the_entrance_intros_a_user_holds_and_only_those_still_valid(): void
    {
        $owner = $this->user();
        $held = $this->ware(6);
        $gone = $this->ware(6);
        $otherKind = $this->ware(5);
        $this->pack($owner, $held, 6);
        $this->pack($owner, $gone, 6, now()->subDay()->timestamp);
        $this->pack($owner, $otherKind, 5);

        $response = $this->getJson('/api/image-intro/' . $owner->id)->assertOk();

        $this->assertTrue((bool) $response->json('success'));
        $this->assertSame([['image' => 'intro.png', 'id' => $held, 'count' => 0]], $response->json('data'));
    }

    public function test_image_intro_is_an_empty_list_for_a_user_with_none_and_refuses_an_unknown_user(): void
    {
        $this->getJson('/api/image-intro/' . $this->user()->id)->assertOk()->assertJsonPath('data', []);

        $this->getJson('/api/image-intro/999999999')->assertStatus(400)->assertJsonPath('message', __('user not found'));
    }

    public function test_profile_frame_wares_lists_only_the_profile_frames_with_the_fields_the_bag_reads(): void
    {
        Sanctum::actingAs($this->user());
        $frame = $this->ware(28, ['img2' => 'frame.svga', 'image_type' => 'svga', 'half_image_profile' => 1]);
        $this->ware(5);

        $rows = collect($this->getJson('/api/profile-frame-wares')->assertOk()->json('data'));

        $mine = $rows->firstWhere('id', $frame);
        $this->assertNotNull($mine, 'the profile frame is listed');
        $this->assertSame(['id', 'img2', 'level', 'image_type', 'half_image_profile'], array_keys($mine));
        $this->assertTrue($mine['half_image_profile'], 'the flag is a boolean for the app');
        $this->assertSame([], $rows->where('id', '!=', $frame)->filter(fn ($r) => DB::table('wares')->where('id', $r['id'])->value('type') !== 28)->values()->all(), 'only kind 28');
    }

    public function test_profile_frame_wares_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/profile-frame-wares')->assertUnauthorized();
    }
}
