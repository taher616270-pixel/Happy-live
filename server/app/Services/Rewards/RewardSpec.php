<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** what to grant: a reward type, its target id in that type, and how long */
final class RewardSpec
{
    public function __construct(
        public readonly string $type,
        public readonly int|string $target,
        public readonly RewardDuration $duration,
    ) {
    }
}
