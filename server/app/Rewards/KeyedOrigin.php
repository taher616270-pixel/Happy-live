<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\GrantOrigin;

/**
 * The origin of a payment that has a name: what the kinds read as the origin (`value()`, the `receive_type` they write and the reason the
 * wallet logs) is the paying feature's own origin, and `key()` is the name of this one payment. A kind that can pay once per name reads it
 * (coins: the wallet credits nothing the second time it sees the key); every other kind ignores it. `inner()` is the origin that was named:
 * a kind that needs the message, the sender or the picture reads them from the {@see RewardContext} it holds ({@see RewardContext::of()}).
 */
final class KeyedOrigin implements GrantOrigin
{
    public function __construct(private readonly GrantOrigin $origin, private readonly string $key)
    {
    }

    public function value(): string
    {
        return $this->origin->value();
    }

    public function key(): string
    {
        return $this->key;
    }

    public function inner(): GrantOrigin
    {
        return $this->origin;
    }
}
