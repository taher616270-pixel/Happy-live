<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;

/**
 * #322 (owner decision, 2026-09-29): the paid custom-background-upload
 * feature is removed, so room_cover is no longer optional at creation
 * (routes/api.php's rooms/create validator: 'nullable' -> 'required'). The
 * app already refuses to submit without one (form_add_info_body.dart:227,
 * verified separately for #322's app-side half, fix/app-room-batch), this
 * pins the backend half of the same contract directly, independent of the
 * app ever reaching it.
 */
class RoomCreateRequiresCoverTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();
        Storage::fake('images');
        DB::table('configs')->where('name', 'paid_room')->delete();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function buyer(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_a_create_with_no_room_cover_at_all_is_refused(): void
    {
        $buyer = $this->buyer();

        $this->postJson('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio'])
            ->assertStatus(422);

        $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count(), 'a room was created without a cover');
    }

    public function test_a_create_with_a_non_image_file_as_room_cover_is_refused(): void
    {
        $buyer = $this->buyer();

        $this->post('api/rooms/create', [
            'room_name' => 'QA', 'type' => 'audio',
            'room_cover' => UploadedFile::fake()->create('not-an-image.txt', 10),
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count());
    }

    public function test_a_create_with_a_real_room_cover_succeeds(): void
    {
        $buyer = $this->buyer();

        $this->post('api/rooms/create', [
            'room_name' => 'QA', 'type' => 'audio', 'room_cover' => $this->fakeRoomCover(),
        ])->assertOk();

        $this->assertSame(1, DB::table('rooms')->where('uid', $buyer->id)->count());
    }

    private function withAvatar(User $user, string $avatar): void
    {
        \Modules\Profile\Entities\Profile::updateOrCreate(['user_id' => $user->id], ['avatar' => $avatar]);
    }

    /** The rooms are audio only since the live split (10-26): a live stream is made by the Live feature, not by rooms/create. */
    public function test_rooms_create_does_not_make_a_live_stream_with_or_without_a_cover(): void
    {
        $owner = $this->buyer();
        $this->withAvatar($owner, 'avatars/qa-owner-1311.png');

        $this->postJson('api/rooms/create', ['room_name' => 'QA Live', 'type' => 'live'])->assertStatus(422);
        $this->post('api/rooms/create', ['room_name' => 'QA Live', 'type' => 'live', 'room_cover' => $this->fakeRoomCover()])->assertStatus(400);

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count(), 'a room was made');
    }

    public function test_a_live_stream_with_an_oversized_cover_is_still_refused(): void
    {
        $owner = $this->buyer();

        $this->post('api/rooms/create', [
            'room_name' => 'QA Live', 'type' => 'live',
            'room_cover' => UploadedFile::fake()->create('big.png', 6000, 'image/png'),
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }

    public function test_an_audio_room_without_a_cover_and_with_a_profile_picture_is_still_refused(): void
    {
        $owner = $this->buyer();
        $this->withAvatar($owner, 'avatars/qa-owner-1311.png');

        $this->postJson('api/rooms/create', ['room_name' => 'QA'])->assertStatus(422);
        $this->postJson('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio'])->assertStatus(422);

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }
}
