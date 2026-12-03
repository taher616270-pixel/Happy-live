<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * A broadcast copied from rooms keeps the id of its source row (live:copy-streams). That is one entity under one id, never two: only rows of type
 * 'live' are copied, and a stream created afterwards starts a million above every room. The rooms' webhook names a target by this number, so the
 * one thing that would make a voice room's event touch a broadcast is a stream sitting on the id of a room that is not a live row; these tests build
 * that shape and show the copy and the id counter never produce it.
 */
final class LiveStreamAndRoomNeverShareAnIdTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('f_live__streams')) {
            $this->markTestSkipped('needs the MySQL schema with f_live__streams');
        }
        File::deleteDirectory(storage_path('app/live-copy'));
        $this->withoutMiddleware(\Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/live-copy'));
        parent::tearDown();
    }

    private function room(string $type): int
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);

        return (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => $type,
            'is_live' => 1, 'is_broadcasting' => 0, 'live_viewers_total' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function trackPublished(string $roomName, int $identity): void
    {
        $this->postJson('/api/utd-stream-webhook', [
            'event' => 'track_published',
            'room' => ['name' => $roomName, 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $identity],
            'track' => ['type' => 'VIDEO', 'sid' => 'TR_' . uniqid()],
        ])->assertOk();
    }

    public function test_the_copy_gives_a_stream_the_id_of_a_live_row_only_never_of_a_voice_room_and_a_voice_room_event_leaves_it_alone(): void
    {
        $audio = $this->room('audio');
        $live = $this->room('live');

        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);

        $this->assertTrue(LiveStream::query()->whereKey($live)->exists(), 'the live row is copied under its own id');
        $this->assertFalse(LiveStream::query()->whereKey($audio)->exists(), 'a voice room is never copied, so no stream sits on its id');
        $this->assertSame(0, DB::table('f_live__streams')->join('rooms', 'rooms.id', '=', 'f_live__streams.id')->where('rooms.type', '!=', 'live')->count());

        $audioOwner = (int) DB::table('rooms')->where('id', $audio)->value('uid');
        $this->trackPublished((string) $audio, $audioOwner);
        $this->assertFalse((bool) LiveStream::query()->where('id', $audio)->exists());
    }

    public function test_a_stream_made_after_the_copy_never_takes_the_id_of_any_room(): void
    {
        $this->room('audio');
        $this->room('live');
        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);

        $owner = User::factory()->create();
        $id = (int) LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => false])->id;

        $this->assertGreaterThan((int) DB::table('rooms')->max('id'), $id, 'above every room');
        $this->assertFalse(DB::table('rooms')->where('id', $id)->exists());
    }

    public function test_the_shape_the_gap_prevents_a_stream_on_a_voice_rooms_id_would_be_hit_by_that_rooms_event(): void
    {
        $audio = $this->room('audio');
        $audioOwner = (int) DB::table('rooms')->where('id', $audio)->value('uid');
        // built by hand: neither the copy nor the id counter can make it
        DB::table('f_live__streams')->insert([
            'id' => $audio, 'owner_id' => $audioOwner, 'title' => 'qa', 'status' => 1, 'is_live' => 1, 'is_broadcasting' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->trackPublished((string) $audio, $audioOwner);

        $this->assertTrue((bool) LiveStream::query()->whereKey($audio)->value('is_broadcasting'), 'the alarm: with a shared id the voice room event reaches the broadcast');
    }
}
