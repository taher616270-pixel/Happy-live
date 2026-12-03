<?php

declare(strict_types=1);

namespace Modules\Live\Events;

/**
 * An engine webhook of the live broadcast: its VIDEO track going on and off air, its PK battles. The broadcast's webhook controller
 * (`POST /api/live-utd-stream-webhook`) dispatches it for `track_published`, `track_unpublished`, `participant_left`, `room_finished`, `live_ended`, `pk_started` and
 * `pk_ended` and for nothing else; the live feature and its PK add-on listen.
 *
 * Dispatched synchronously inside the webhook request: a listener that throws makes the webhook answer 500, so the engine's relay
 * retries it. Listeners must be idempotent (the relay retries).
 */
final class LiveStreamWebhookReceived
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
