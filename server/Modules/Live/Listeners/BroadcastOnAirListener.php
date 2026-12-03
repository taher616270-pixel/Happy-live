<?php

declare(strict_types=1);

namespace Modules\Live\Listeners;

use Modules\Live\Events\LiveStreamWebhookReceived;
use Modules\Live\Models\LiveStream;
use Modules\Live\Services\StreamLifecycle;

/**
 * A VIDEO track of the stream OWNER is the authoritative "the broadcast has actually started" signal - the exact moment the stream may
 * enter the on-air list (set here, not when the host opens the stream) - and his video track going away delists it at once. `live_ended` and
 * `room_finished` (the engine's room finished) end the stream, and the host leaving takes it off air. Idempotent: the relay retries a webhook.
 */
final class BroadcastOnAirListener
{
    public function __construct(private readonly StreamLifecycle $lifecycle)
    {
    }

    public function handle(LiveStreamWebhookReceived $webhook): void
    {
        $stream = $this->stream($webhook->roomName());
        if ($stream === null) {
            return;
        }

        if (in_array($webhook->name, ['live_ended', 'room_finished'], true)) {
            $this->lifecycle->end($stream);

            return;
        }

        if ($webhook->name === 'participant_left') {
            // the host left (crash or clean exit): the broadcast is not on air any more
            if ($webhook->participantId() === (int) $stream->owner_id) {
                $this->lifecycle->setBroadcasting($stream, false);
            }

            return;
        }

        if ($webhook->trackType() !== 'VIDEO') {
            return;
        }
        $on = match ($webhook->name) {
            'track_published' => true,
            'track_unpublished' => false,
            default => null,
        };
        if ($on !== null && $webhook->participantId() === (int) $stream->owner_id) {
            $this->lifecycle->setBroadcasting($stream, $on);
        }
    }

    /** The engine names the broadcast by its id: exactly a stream id (no leading zero, no suffix). */
    private function stream(?string $roomName): ?LiveStream
    {
        if ($roomName === null || ! preg_match('/^[1-9][0-9]*$/D', $roomName)) {
            return null;
        }

        return LiveStream::query()->find((int) $roomName);
    }
}
