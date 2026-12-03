<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Events;

/**
 * An engine webhook the base has no business handling itself: the live feature (its VIDEO track, its PK battles) listens.
 * The webhook controller dispatches it for `track_published`, `track_unpublished`, `participant_left`, `room_finished`, `live_ended`, `pk_started` and `pk_ended`
 * and for nothing else, before the voice room's own handler of the event runs (so a handler that returns early never hides it from a listener);
 * with no listener (the live feature is not installed) the event is simply ignored, answered 200 like any known event.
 *
 * Dispatched synchronously inside the webhook request: a listener that throws makes the webhook answer 500, so the engine's relay
 * retries it, exactly as a handler of the controller itself would. Listeners must be idempotent (the relay retries).
 */
final class UtdStreamWebhookReceived
{
    private const TRACK_TYPE_NAMES = [0 => 'AUDIO', 1 => 'VIDEO', 2 => 'DATA'];

    /** @param array<string,mixed> $data the webhook body as the engine sent it */
    public function __construct(
        public readonly string $name,
        public readonly array $data,
    ) {
    }

    /**
     * The engine forwards the RAW media-server event under the default (v1) schema, where track.type is the numeric protobuf enum
     * (0=AUDIO, 1=VIDEO, 2=DATA); under v2 it is already the name. Both are accepted.
     */
    public function trackType(): ?string
    {
        $type = $this->data['track']['type'] ?? null;

        if (is_int($type) || (is_string($type) && ctype_digit($type))) {
            return self::TRACK_TYPE_NAMES[(int) $type] ?? null;
        }

        return is_string($type) ? strtoupper($type) : null;
    }

    public function participantId(): int
    {
        return (int) ($this->data['participant']['identity'] ?? 0);
    }

    public function roomName(): ?string
    {
        $name = $this->data['room']['name'] ?? null;

        return is_string($name) ? $name : null;
    }
}
