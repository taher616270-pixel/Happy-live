<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\SkipReason;

/** Thrown by an atomic {@see Rewards::give()} when one item was not given: the whole call is rolled back, nothing of it stays. */
final class RewardNotGiven extends \RuntimeException
{
    public function __construct(public readonly RewardItem $item, public readonly SkipReason $reason)
    {
        parent::__construct("reward '{$item->kind}:{$item->target}' was not given ({$reason->value}), the whole call is rolled back");
    }
}
