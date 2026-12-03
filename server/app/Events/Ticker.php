<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The public ticker: one channel every app instance listens on (`ticker`, event `Ticker`), outside any screen. The base only carries it;
 * what it says is the payload of whoever fires it, which the base never reads.
 *
 * Broadcast synchronously: the publish is capped (short timeout, failures swallowed by the broadcaster), so there is no second queue hop
 * that could die on a missing broadcast worker - the ticker fires the instant the caller runs.
 */
class Ticker implements ShouldBroadcastNow
{
    use Dispatchable;

    public const CHANNEL = 'ticker';

    /** @param  array<string, mixed>  $data */
    public function __construct(public array $data)
    {
    }

    public function broadcastOn(): Channel
    {
        return new Channel(self::CHANNEL);
    }

    public function broadcastAs(): string
    {
        return 'Ticker';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->data;
    }
}
