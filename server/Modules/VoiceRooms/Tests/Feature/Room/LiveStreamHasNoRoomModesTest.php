<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\Setting;
use App\Models\User;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Live streams have no room or seat modes - only their
 * normal view plus PK. Room modes belong to audio rooms. So no switch on the
 * Room Modes page may stop a live stream from being created, edited or joined,
 * whatever state the switches are in - including a stale "room_mode_0 = off"
 * row left from when mode 0 was the live copy of the 9-seat layout.
 */
#[Group('needs:Live')]
class LiveStreamHasNoRoomModesTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Live');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'settings', 'configs', 'room_microphones'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` missing");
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

    /** Every catalogue switch off, the stale live switch off, YouTube off. */
    private function closeEveryMode(): void
    {
        $keys = array_map(fn($id) => RoomModeService::settingKey($id), array_keys(RoomModeService::MODES));
        $keys[] = 'room_mode_0';
        $keys[] = 'youtube_status';

        foreach ($keys as $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => '0']);
        }
        Cache::flush();

        $this->assertSame([], RoomModeService::enabledSwitchableIds(), 'precondition: every mode is closed');
    }

    /** The rooms make no live stream any more (live split): with every mode off the create still answers the type rule, not a mode rule. */
    public function test_rooms_create_refuses_a_live_type_whatever_the_mode_switches_say(): void
    {
        $this->closeEveryMode();
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        foreach ([null, 0, 3, 5, 42] as $mode) {
            $this->post('api/rooms/create', array_filter(['room_name' => 'QA Live', 'type' => 'live', 'mode' => $mode, 'room_cover' => $this->fakeRoomCover()], fn ($v) => $v !== null))
                ->assertStatus(400)->assertJsonPath('message', 'Room type not matched');
        }

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }

    /** The audio side still refuses: the switches keep meaning what they did for audio rooms. */
    public function test_the_same_switches_still_refuse_an_audio_room_mode(): void
    {
        $this->closeEveryMode();
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $this->post('api/rooms/create', ['room_name' => 'QA Audio', 'type' => 'audio', 'mode' => 3, 'room_cover' => $this->fakeRoomCover()])
            ->assertStatus(400);

        $this->assertSame(0, DB::table('rooms')->where('uid', $owner->id)->count());
    }

    /** A live row is not a room's to edit (the rooms read audio only): the edit answers 400 and the row stays as it was. */
    public function test_rooms_edit_leaves_a_live_row_alone(): void
    {
        $this->closeEveryMode();
        $owner = User::factory()->create();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 0, 'room_pass' => null, 'type' => 'live', 'is_live' => 1,
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Live', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($owner);

        // The {id} of rooms/{id}/edit is the OWNER uid.
        $this->postJson("api/rooms/{$owner->id}/edit", ['type' => 'live', 'room_description' => 'renamed', 'room_intro' => 'old key', 'mode' => 3])
            ->assertStatus(400);

        $this->assertNotSame('renamed', DB::table('rooms')->where('id', $roomId)->value('room_description'));
        $this->assertSame(0, (int) DB::table('rooms')->where('id', $roomId)->value('mode'));
    }

    public function test_a_streaming_token_is_not_touched_by_the_mode_switches(): void
    {
        $this->closeEveryMode();
        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);
        Sanctum::actingAs(User::factory()->create());

        // What the live screen sends: no mode_id at all.
        $this->postJson('api/stream/token', [
            'room_name' => 'qa-live-' . uniqid(), 'service' => 'streaming', 'role' => 'host',
        ])->assertOk();

        // And a mode_id is not rewritten into a downgrade on the live path.
        $this->postJson('api/stream/token', [
            'room_name' => 'qa-live-' . uniqid(), 'service' => 'streaming', 'role' => 'host', 'mode_id' => '3',
        ])->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (str_ends_with($request->url(), '/token')) {
                $sent[] = $request->data();
            }

            return true;
        });

        $this->assertCount(2, $sent);
        $this->assertSame('live_stream', $sent[0]['type']);
        $this->assertArrayNotHasKey('mode_id', $sent[0]);
        $this->assertSame('3', $sent[1]['mode_id']);
        $this->assertArrayNotHasKey('seat_count', $sent[1]);
    }
}
