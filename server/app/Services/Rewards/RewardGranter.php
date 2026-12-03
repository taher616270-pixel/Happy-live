<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/**
 * One reward type, implemented and registered by the feature that owns it (sig B1/B2/B4).
 * The base grants, takes back and labels rewards through RewardGrant::for($type) without naming the feature.
 */
interface RewardGranter
{
    /** the reward type this granter serves, e.g. 'credit' */
    public function type(): string;

    /** would grant() skip this spec for a reason in the spec itself? No writes, no user (admin save-time check) */
    public function check(RewardSpec $spec): ?SkipReason;

    /** Skipped for bad data; throws for programming or database errors (never swallowed) */
    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome;

    /** take back what $origin gave of this type; a null $target is everything $origin gave the user */
    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome;

    /**
     * how the panel shows the targets on a reward card
     *
     * @param  array<int,int|string>  $targets
     * @return array<int|string,array{name:?string,image:?string}>  keyed by target; unknown targets are absent
     */
    public function labels(array $targets): array;
}
