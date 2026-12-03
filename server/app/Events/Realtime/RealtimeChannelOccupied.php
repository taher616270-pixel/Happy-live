<?php

declare(strict_types=1);

namespace App\Events\Realtime;

/**
 * A channel got its first subscriber (Pusher webhook channel_occupied).
 * Dispatched by the webhook route (POST /api/realtime/webhook) after its signature was verified; a feature listens, the base names no one.
 * Pusher may send the same webhook twice and out of order: a listener must be idempotent and may compare $timeMs.
 */
final class RealtimeChannelOccupied
{
    public function __construct(
        public readonly string $channel,
        public readonly int $timeMs,
    ) {
    }
}
