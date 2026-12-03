<?php

declare(strict_types=1);

namespace App\Events\Realtime;

/**
 * A client sent an event on a private or presence channel (Pusher webhook client_event). $data is the text the client sent (already decrypted on a private-encrypted channel); $userId is set on presence channels only. Never trust it as the user: the channel authorization decided who may speak, not what he says.
 * Dispatched by the webhook route (POST /api/realtime/webhook) after its signature was verified; a feature listens, the base names no one.
 * Pusher may send the same webhook twice and out of order: a listener must be idempotent and may compare $timeMs.
 */
final class RealtimeClientEvent
{
    public function __construct(
        public readonly string $channel,
        public readonly string $event,
        public readonly string $data,
        public readonly string $socketId,
        public readonly ?string $userId,
        public readonly int $timeMs,
    ) {
    }
}
