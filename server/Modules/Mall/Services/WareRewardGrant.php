<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardGranter;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;

/**
 * The older RewardGrant port of the 'ware' kind, for the askers that have not moved to the engine (Levels, DailyPrize, Tasks). It holds no logic of
 * its own: every answer is the one of {@see WareKind}, so those askers get what the engine gives. It goes when the last of them moves (P3).
 */
final class WareRewardGrant implements RewardGranter
{
    public function type(): string
    {
        return 'ware';
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return (new WareKind())->check($spec);
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return (new WareKind())->grant($userId, $spec, $origin);
    }

    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        return RevokeOutcome::cannotRevoke('a level reward ware is not taken back through the port');
    }

    public function labels(array $targets): array
    {
        return (new WareKind())->labels($targets);
    }
}
