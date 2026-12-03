<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\Rewards;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\SkipReason;
use Modules\Levels\Entities\RewardLevelInterval;

/**
 * One level reward given through the reward engine (`Rewards::give`, surface `level_interval`). The payment is named by the user and the
 * interval (`level_interval:{user}:{interval}`) and the stored row, so the engine's ledger is a second guard behind LevelRewardOnce: a retry
 * of the same reward is a duplicate and gives nothing. The reward's own days are used when they are real, else the product's own duration
 * (what PackDuration always decided for vip and ware). Items are given one by one, in the order of the interval, as the jobs always did.
 */
final class LevelRewardGrant
{
    public const SURFACE = 'level_interval';

    /** Types a level reward gives; any other type a form may still offer (a badge) is not given, as it never was. */
    public const TYPES = ['coins', 'vip', 'ware'];

    public static function handles(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    public static function give(int $userId, RewardLevelInterval $reward, string $source): GrantOutcome
    {
        $result = app(Rewards::class)->give(
            self::SURFACE,
            $userId,
            [new RewardItem((string) $reward->type, (int) $reward->target, (int) $reward->expire > 0 ? (int) $reward->expire : null, $reward->id)],
            new RewardContext(key: self::SURFACE . ':' . $userId . ':' . (int) $reward->level_interval_id, origin: $source),
        );

        return $result->outcomes()[0];
    }

    /** this outcome is a payment the ledger already held: the reward was given by an earlier run, so it is recorded and not announced again */
    public static function wasAlreadyGiven(GrantOutcome $outcome): bool
    {
        return $outcome->reason() === SkipReason::Duplicate;
    }
}
