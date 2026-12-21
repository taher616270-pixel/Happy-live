<?php

namespace Modules\GamesUtd\Services\Studio;

/**
 * The studio wallet's answer for one call: whether it succeeded, why, and the balance. `block` is the reason the
 * studio must go into FULL HOLD (studio_hour_block or studio_day_block), set only on the call that passed the limit;
 * the caller acts on it after the transaction.
 */
final class StudioOutcome
{
    public function __construct(public readonly bool $ok, public readonly string $reason, public readonly int $balance, public readonly ?string $block = null)
    {
    }
}
