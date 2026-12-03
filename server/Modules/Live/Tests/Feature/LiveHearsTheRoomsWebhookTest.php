<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The engine sends every event of a project to one url; on a server with voice rooms that is the rooms' webhook (POST /api/utd-stream-webhook).
 * The broadcast hears what concerns it there: its owner's VIDEO track puts it on air or off air, and a voice room's event touches no broadcast.
 */
final class LiveHearsTheRoomsWebhookTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware(\Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class);
        $this->withoutMiddleware(\Modules\Live\Http\Middleware\VerifyLiveStreamWebhook::class);
    }

    private function stream(User $owner): int
    {
        return (int) LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => false])->id;
    }

    private function hook(string $url, string $event, string $room, int $identity, mixed $type): void
    {
        $this->postJson($url, [
            'event' => $event,
            'room' => ['name' => $room, 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $identity],
            'track' => ['type' => $type, 'sid' => 'TR_' . uniqid()],
        ])->assertOk();
    }

    private function onAir(int $id): bool
    {
        return (bool) LiveStream::query()->whereKey($id)->value('is_broadcasting');
    }

    public function test_the_rooms_webhook_puts_a_broadcast_on_air_and_takes_it_off(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner);

        $this->hook('/api/utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);
        $this->assertTrue($this->onAir($id));

        $this->hook('/api/utd-stream-webhook', 'track_unpublished', (string) $id, $owner->id, 'VIDEO');
        $this->assertFalse($this->onAir($id));
    }

    public function test_both_urls_for_one_event_leave_the_same_state(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner);

        $this->hook('/api/utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);
        $this->hook('/api/live-utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);
        $this->assertTrue($this->onAir($id));
        $this->assertSame(1, LiveStream::query()->where('owner_id', $owner->id)->count());
    }

    public function test_an_event_of_a_voice_room_touches_no_broadcast(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $id = $this->stream($other);
        $roomName = (string) ($id + 777777); // not a stream of this feature: a voice room's name

        $this->hook('/api/utd-stream-webhook', 'track_published', $roomName, $owner->id, 1);
        $this->hook('/api/utd-stream-webhook', 'track_published', $roomName, $other->id, 1);
        $this->assertFalse($this->onAir($id), 'a voice room event never puts a broadcast on air');
        $this->assertSame(1, LiveStream::query()->count() - LiveStream::query()->where('id', '!=', $id)->count());
    }

    private function end(string $event, string $room, int $identity): void
    {
        $this->postJson('/api/utd-stream-webhook', [
            'event' => $event,
            'room' => ['name' => $room, 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $identity],
        ])->assertOk();
    }

    public function test_the_host_leaving_takes_the_broadcast_off_air_but_a_guest_leaving_does_not(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $id = $this->stream($owner);
        $this->hook('/api/utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);

        $this->end('participant_left', (string) $id, $guest->id);
        $this->assertTrue($this->onAir($id), 'a guest leaving leaves it on air');

        $this->end('participant_left', (string) $id, $owner->id);
        $this->assertFalse($this->onAir($id));
        $this->assertTrue((bool) LiveStream::query()->whereKey($id)->value('is_live'), 'the host leaving is not the end of the broadcast');
    }

    public function test_room_finished_and_live_ended_end_the_broadcast(): void
    {
        foreach (['room_finished', 'live_ended'] as $event) {
            $owner = User::factory()->create();
            $id = $this->stream($owner);
            $this->hook('/api/utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);

            $this->end($event, (string) $id, $owner->id);

            $row = LiveStream::query()->find($id);
            $this->assertFalse((bool) $row->is_live, "$event ends it");
            $this->assertFalse((bool) $row->is_broadcasting);
        }
    }

    public function test_the_end_of_a_voice_room_touches_no_broadcast(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner);
        $this->hook('/api/utd-stream-webhook', 'track_published', (string) $id, $owner->id, 1);
        $voiceRoom = (string) ($id + 777777);

        foreach (['participant_left', 'room_finished', 'live_ended'] as $event) {
            $this->end($event, $voiceRoom, $owner->id);
        }
        $row = LiveStream::query()->find($id);
        $this->assertTrue((bool) $row->is_live);
        $this->assertTrue((bool) $row->is_broadcasting);
    }
}
