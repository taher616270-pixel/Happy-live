<?php

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Live\Events\LiveStreamWebhookReceived;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * A track event that arrives on the rooms' url (`/api/utd-stream-webhook`, the one the engine is given) reaches the broadcast's listeners
 * through ONE `LiveStreamWebhookReceived`, and the on-air listener (registered once) runs once for it, as it does on the broadcast's own url.
 */
class LiveRoomsUrlRunsTheListenersOnceTest extends TestCase
{
    use DatabaseTransactions;

    private int $events = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([\Modules\Live\Http\Middleware\VerifyLiveStreamWebhook::class, \Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class]);
        Event::listen(LiveStreamWebhookReceived::class, function () {
            $this->events++;
        });
    }

    private function sendTrack(string $url, int $streamId, int $identity): void
    {
        $this->events = 0;
        $this->postJson($url, [
            'event' => 'track_published',
            'room' => ['name' => (string) $streamId, 'sid' => 'RM_x'],
            'participant' => ['identity' => (string) $identity],
            'track' => ['type' => 1, 'sid' => 'TR_x'],
        ])->assertOk();
    }

    private function stream(User $owner): int
    {
        return (int) LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'status' => 1, 'is_live' => true, 'is_broadcasting' => false])->id;
    }

    public function test_a_track_event_on_the_rooms_url_is_one_event_and_one_run_of_the_on_air_listener(): void
    {
        $owner = User::factory()->create();

        $this->sendTrack('/api/live-utd-stream-webhook', $this->stream($owner), $owner->id);
        $this->assertSame(1, $this->events, 'the own url of the broadcast raises one event');

        $id = $this->stream($owner);
        $this->sendTrack('/api/utd-stream-webhook', $id, $owner->id);

        $this->assertTrue((bool) LiveStream::query()->whereKey($id)->value('is_broadcasting'), 'the rooms url still puts the broadcast on air');
        $this->assertSame(1, $this->events, 'one LiveStreamWebhookReceived for one event');
        // the on-air listener is reached only through that event: registered once, one event is one run
        $onAir = array_filter(
            app('events')->getListeners(LiveStreamWebhookReceived::class),
            fn ($l) => str_contains(json_encode(array_map(fn ($v) => is_string($v) ? $v : '', (new \ReflectionFunction($l))->getStaticVariables())), 'BroadcastOnAirListener'),
        );
        $this->assertCount(1, $onAir, 'the on-air listener is registered once');
    }
}
