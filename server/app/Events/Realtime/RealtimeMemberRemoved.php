<?php

declare(strict_types=1);

namespace App\Events\Realtime;

/**
 * A user left a presence channel (Pusher webhook member_removed). $userId is the id the channel authorization gave (a string, as Pusher sends it).
 * Dispatched by the webhook route (POST /api/realtime/webhook) after its signature was verified; a feature listens, the base names no one.
 * Pusher may send the same webhook twice and out of order: a listener must be idempotent and may compare $timeMs.
 */
final class RealtimeMemberRemoved
{
    public function __construct(
        public readonly string $channel,
        public readonly string $userId,
        public readonly int $timeMs,
    ) {
    }
}
