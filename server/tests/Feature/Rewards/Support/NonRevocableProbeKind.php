<?php

namespace Tests\Feature\Rewards\Support;

use App\Rewards\Contracts\RewardKind;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;

/** A kind that can give but cannot take back (it does not implement RevocableKind): what a coins kind is to the engine. */
class NonRevocableProbeKind implements RewardKind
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
        return 'Probe ' . $this->key;
    }

    public function available(): bool
    {
        return true;
    }

    public function offeredAt(string $surface): bool
    {
        return true;
    }

    public function isAmount(): bool
    {
        return true;
    }

    public function selectable(): ?array
    {
        return null;
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return null;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return GrantOutcome::granted();
    }

    public function labels(array $targets): array
    {
        return [];
    }
}
