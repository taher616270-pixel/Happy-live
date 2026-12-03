<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Illuminate\Support\Facades\Log;
use App\Rewards\Contracts\RewardKind;

/** The kind nobody serves (the owner is not installed): an old row keeps its history, it is not offered, it is never granted, and asking it to grant is written at level error. */
final class NullRewardKind implements RewardKind
{
    public function __construct(private readonly string $key)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->key;
    }

    public function available(): bool
    {
        return false;
    }

    public function offeredAt(string $surface): bool
    {
        return false;
    }

    public function isAmount(): bool
    {
        return false;
    }

    public function selectable(): ?array
    {
        return null;
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return SkipReason::FeatureClosed;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        Log::error("Rewards: no feature serves the '{$this->key}' kind, the reward was not given", ['user_id' => $userId, 'target' => $spec->target, 'origin' => $origin->value()]);

        return GrantOutcome::skipped(SkipReason::FeatureClosed);
    }

    public function labels(array $targets): array
    {
        return [];
    }
}
