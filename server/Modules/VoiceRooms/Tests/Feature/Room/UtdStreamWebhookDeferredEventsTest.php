<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * 94 dropped events/day were measured, 10 event types wide, all
 * falling into the `default => Log::error('Unknown ...')` branch. This pins
 * the explicit whitelist for 9 of them (live_ended is pinned separately in
 * UtdStreamWebhookLiveEndedTest): each must log at DEBUG (deliberately
 * deferred, not lost) instead of ERROR (unrecognized), and the webhook must
 * still return 200 (engine retries any non-2xx into the dead-letter queue).
 *
 * Payload shapes are copied from utdsoftware.com/ar/developers/webhooks —
 * the only source available (no production sample of these 9 types yet).
 *
 * Three different reasons, three different groups — see the comments in
 * UtdStreamWebhookController::handle:
 *  - stage_* (6): no backend stage concept, no confirmed app contract.
 *  - seat_* (4): mic seats are already owned by the kit's own
 *    `_seat_update` protocol — writing room_microphones here too would be a
 *    second source of truth.
 *  - participant_role_changed: a role decision already made elsewhere
 *    (role.changed_by/role.reason in the payload); authority unconfirmed.
 *
 * A genuinely unrecognized event type must still hit Log::error — the
 * difference between "deferred on purpose" and "unknown" must stay visible.
 */
#[Group('needs:Events')]
class UtdStreamWebhookDeferredEventsTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Events');
        $this->withoutMiddleware(\Modules\VoiceRooms\Http\Middleware\VerifyUtdStreamWebhook::class);
    }

    public static function deferredEventPayloads(): array
    {
        return [
            'stage_request' => [[
                'event' => 'stage_request',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'stage_joined' => [[
                'event' => 'stage_joined',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'stage_left' => [[
                'event' => 'stage_left',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'stage_invitation_sent' => [[
                'event' => 'stage_invitation_sent',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'stage_invitation_declined' => [[
                'event' => 'stage_invitation_declined',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'stage_invitation_accepted' => [[
                'event' => 'stage_invitation_accepted',
                'room' => ['name' => '9656', 'sid' => 'RM_stage'],
                'participant' => ['identity' => '524'],
            ]],
            'seat_taken' => [[
                'event' => 'seat_taken',
                'room' => ['name' => '9656', 'sid' => 'RM_seat'],
                'participant' => ['identity' => '524'],
                'seat' => ['index' => 2],
            ]],
            'seat_left' => [[
                'event' => 'seat_left',
                'room' => ['name' => '9656', 'sid' => 'RM_seat'],
                'participant' => ['identity' => '524'],
                'seat' => ['index' => 2],
            ]],
            'seat_locked' => [[
                'event' => 'seat_locked',
                'room' => ['name' => '9656', 'sid' => 'RM_seat'],
                'seat' => ['index' => 2],
            ]],
            'seat_unlocked' => [[
                'event' => 'seat_unlocked',
                'room' => ['name' => '9656', 'sid' => 'RM_seat'],
                'seat' => ['index' => 2],
            ]],
            'participant_role_changed' => [[
                'event' => 'participant_role_changed',
                'room' => ['name' => '9656', 'sid' => 'RM_role'],
                'participant' => ['identity' => '524'],
                'role' => ['previous' => 'audience', 'current' => 'host', 'changed_by' => '1', 'reason' => 'owner'],
            ]],
        ];
    }

    /**
     * @dataProvider deferredEventPayloads
     */
    public function test_deferred_event_logs_at_debug_not_error(array $payload): void
    {
        Log::spy();

        $this->postJson('/api/utd-stream-webhook', $payload)
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        Log::shouldHaveReceived('debug')
            ->once()
            ->withArgs(fn ($message) => is_string($message) && str_contains($message, 'deferred'));
        Log::shouldNotHaveReceived('error');
    }

    public function test_a_genuinely_unknown_event_still_logs_at_error(): void
    {
        Log::spy();

        $this->postJson('/api/utd-stream-webhook', [
            'event' => 'some_future_event_type',
            'room' => ['name' => '9656'],
        ])->assertOk();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'Unknown UTD-Stream webhook event'));
        Log::shouldNotHaveReceived('debug');
    }
}
