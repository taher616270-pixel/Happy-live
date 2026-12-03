<?php

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Live\Events\LiveStreamWebhookReceived;
use Modules\Live\Listeners\BroadcastOnAirListener;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The owner's VIDEO track on the engine is the live feature's "the broadcast is on air" signal, and the engine's room finishing (or the host
 * leaving) is its end. The webhook controller tells the feature (LiveStreamWebhookReceived); the feature's listener flips the stream's own
 * flags (`f_live__streams`), which the on-air list gates on. The engine names the broadcast by its stream id.
 */
class LiveWebhookTrackTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware(\Modules\Live\Http\Middleware\VerifyLiveStreamWebhook::class);
    }

    private function stream(User $owner, bool $broadcasting = false): int
    {
        return (int) LiveStream::query()->create([
            'owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => $broadcasting,
        ])->id;
    }

    private function hook(string $event, int $streamId, int $identity, mixed $type = null): void
    {
        $this->postJson('/api/live-utd-stream-webhook', array_filter([
            'event' => $event,
            'room' => ['name' => (string) $streamId, 'sid' => 'RM_' . uniqid()],
            'participant' => ['identity' => (string) $identity],
            'track' => $type === null ? null : ['type' => $type, 'sid' => 'TR_' . uniqid()],
        ]))->assertOk();
    }

    private function onAir(int $id): bool
    {
        return (bool) LiveStream::query()->whereKey($id)->value('is_broadcasting');
    }

    public function test_the_owners_video_track_puts_the_broadcast_on_air_and_takes_it_off(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner);

        $this->hook('track_published', $id, $owner->id, 1);                 // the engine's numeric enum: 1 = VIDEO
        $this->assertTrue($this->onAir($id), 'a VIDEO track of the owner lists the broadcast');

        $this->hook('track_unpublished', $id, $owner->id, 'VIDEO');         // v2 schema: the name
        $this->assertFalse($this->onAir($id), 'his video going away delists it');
    }

    public function test_only_the_owners_video_counts(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $id = $this->stream($owner);

        $this->hook('track_published', $id, $guest->id, 1);   // a guest's video
        $this->assertFalse($this->onAir($id), 'a guest publishing video does not list the broadcast');

        $this->hook('track_published', $id, $owner->id, 0);   // the owner's AUDIO
        $this->assertFalse($this->onAir($id), 'the owner publishing only audio does not list it either');

        $this->hook('track_published', $id, $owner->id, 2);   // DATA
        $this->assertFalse($this->onAir($id));
    }

    public function test_a_guests_video_going_away_does_not_delist_the_broadcast(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $id = $this->stream($owner, broadcasting: true);

        $this->hook('track_unpublished', $id, $guest->id, 1);

        $this->assertTrue($this->onAir($id));
    }

    public function test_the_host_leaving_takes_it_off_air_and_a_guest_leaving_does_not(): void
    {
        $owner = User::factory()->create();
        $guest = User::factory()->create();
        $id = $this->stream($owner, broadcasting: true);

        $this->hook('participant_left', $id, $guest->id);
        $this->assertTrue($this->onAir($id));

        $this->hook('participant_left', $id, $owner->id);
        $this->assertFalse($this->onAir($id));
    }

    public function test_the_engines_room_finishing_ends_the_stream(): void
    {
        foreach (['live_ended', 'room_finished'] as $event) {
            $owner = User::factory()->create();
            $id = $this->stream($owner, broadcasting: true);
            LiveStream::query()->whereKey($id)->update(['live_viewers_total' => 9]);

            $this->hook($event, $id, 0);
            $this->hook($event, $id, 0);   // the relay retries: ending twice is the same as once

            $stream = LiveStream::query()->find($id);
            $this->assertFalse($stream->is_live, $event);
            $this->assertFalse($stream->is_broadcasting, $event);
            $this->assertSame(0, $stream->live_viewers_total, $event);
        }
    }

    public function test_a_name_that_is_not_exactly_a_stream_id_touches_nothing(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner, broadcasting: true);

        foreach (["0{$id}", "{$id}abc", "{$id}.5"] as $name) {
            $this->postJson('/api/live-utd-stream-webhook', ['event' => 'live_ended', 'room' => ['name' => $name]])->assertOk();
        }
        $this->assertTrue(LiveStream::query()->find($id)->is_live);
    }

    public function test_the_webhook_tells_the_listener_and_nothing_flips_without_it(): void
    {
        $owner = User::factory()->create();
        $id = $this->stream($owner);

        // nobody listens: the webhook still answers 200 and the stream is not listed
        Event::forget(LiveStreamWebhookReceived::class);
        $this->hook('track_published', $id, $owner->id, 1);

        $this->assertFalse($this->onAir($id), 'without the listener nothing lists a broadcast');

        Event::listen(LiveStreamWebhookReceived::class, BroadcastOnAirListener::class);
        $this->hook('track_published', $id, $owner->id, 1);
        $this->assertTrue($this->onAir($id));
    }

    public function test_pk_events_answer_ok_without_a_listener(): void
    {
        Event::forget(LiveStreamWebhookReceived::class);

        foreach (['pk_started', 'pk_ended'] as $event) {
            $this->postJson('/api/live-utd-stream-webhook', ['event' => $event, 'battle' => ['battle_id' => 'b-' . uniqid(), 'status' => 'active']])
                ->assertOk();
        }
    }
}
