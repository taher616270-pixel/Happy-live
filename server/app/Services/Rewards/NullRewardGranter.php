<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** a reward type no installed feature serves: nothing is granted, nothing to take back, no labels */
final class NullRewardGranter implements RewardGranter
{
    public function __construct(private readonly string $type)
    {
    }

    public function type(): string
    {
        return $this->type;
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return SkipReason::FeatureClosed;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return GrantOutcome::skipped(SkipReason::FeatureClosed);
    }

    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        return RevokeOutcome::nothingToRevoke();
    }

    public function labels(array $targets): array
    {
        return [];
    }
}
