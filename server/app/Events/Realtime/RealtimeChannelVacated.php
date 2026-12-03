<?php

declare(strict_types=1);

namespace App\Events\Realtime;

/**
 * A channel lost its last subscriber (Pusher webhook channel_vacated).
 * Dispatched by the webhook route (POST /api/realtime/webhook) after its signature was verified; a feature listens, the base names no one.
 * Pusher may send the same webhook twice and out of order: a listener must be idempotent and may compare $timeMs.
 */
final class RealtimeChannelVacated
{
    public function __construct(
        public readonly string $channel,
        public readonly int $timeMs,
    ) {
    }
}
