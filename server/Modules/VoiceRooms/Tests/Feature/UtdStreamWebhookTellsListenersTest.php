<?php

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\VoiceRooms\Events\UtdStreamWebhookReceived;
use Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook;
use Tests\TestCase;

/**
 * The engine's webhook of the rooms (POST /api/utd-stream-webhook) tells the features that follow the engine's rooms and tracks, by the event's own name and with the body as the engine
 * sent it: `track_published`, `track_unpublished`, `participant_left`, `room_finished`, `live_ended`, `pk_started` and `pk_ended`. The voice room's own handlers run as they always did; the
 * event is dispatched first, so a handler that returns early (a participant with no identity) never hides it from a listener. Nothing else is told.
 */
class UtdStreamWebhookTellsListenersTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyUtdStreamWebhook::class);
    }

    /** @return array<string, array{0: string}> */
    public static function told(): array
    {
        return array_map(fn (string $e) => [$e], array_combine(
            ['track_published', 'track_unpublished', 'participant_left', 'room_finished', 'live_ended', 'pk_started', 'pk_ended'],
            ['track_published', 'track_unpublished', 'participant_left', 'room_finished', 'live_ended', 'pk_started', 'pk_ended'],
        ));
    }

    /** @return array<string, mixed> */
    private function body(string $event): array
    {
        return [
            'event' => $event,
            'room' => ['name' => 'stream-4242', 'sid' => 'RM_x'],
            'participant' => ['identity' => '0'], // no user: the voice room's handlers return at once, the event is still told
            'track' => ['type' => 1, 'sid' => 'TR_x'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('told')]
    public function test_the_listeners_are_told_the_event_by_its_name_with_the_body_as_it_came(string $event): void
    {
        Event::fake([UtdStreamWebhookReceived::class]);
        $body = $this->body($event);

        $this->postJson('api/utd-stream-webhook', $body)->assertOk();

        Event::assertDispatchedTimes(UtdStreamWebhookReceived::class, 1);
        Event::assertDispatched(UtdStreamWebhookReceived::class, function (UtdStreamWebhookReceived $told) use ($event, $body) {
            return $told->name === $event && $told->data === $body && $told->roomName() === 'stream-4242';
        });
    }

    /** @return array<string, array{0: string}> */
    public static function notTold(): array
    {
        return [
            'participant_joined' => ['participant_joined'],
            'room_started' => ['room_started'],
            'call_ringing' => ['call_ringing'],
            'seat_taken' => ['seat_taken'],
            'pk_invited' => ['pk_invited'],
            'an unknown one' => ['something_new'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notTold')]
    public function test_every_other_event_is_the_voice_rooms_alone(string $event): void
    {
        Event::fake([UtdStreamWebhookReceived::class]);

        $this->postJson('api/utd-stream-webhook', $this->body($event))->assertOk();

        Event::assertNotDispatched(UtdStreamWebhookReceived::class);
    }

    public function test_a_track_event_is_told_once_not_twice(): void
    {
        Event::fake([UtdStreamWebhookReceived::class]);

        $this->postJson('api/utd-stream-webhook', $this->body('track_published'))->assertOk();
        $this->postJson('api/utd-stream-webhook', $this->body('track_unpublished'))->assertOk();

        Event::assertDispatchedTimes(UtdStreamWebhookReceived::class, 2);
    }

    public function test_a_listener_that_fails_makes_the_webhook_answer_500_so_the_engine_retries(): void
    {
        Event::listen(UtdStreamWebhookReceived::class, function () {
            throw new \RuntimeException('listener failed');
        });

        $this->postJson('api/utd-stream-webhook', $this->body('room_finished'))->assertStatus(500);
    }
}
