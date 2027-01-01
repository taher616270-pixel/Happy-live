<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardGranter;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Illuminate\Support\Facades\Log;

/**
 * VIP side of the OLDER reward port (RewardGrant), kept only for the callers that still ask it by name (the level jobs, the couple rewards):
 * it holds no logic any more, every call goes to {@see VipKind}, the one kind of the engine. It goes with those callers (P3 of the rewards
 * engine plan). What the old granter always did stays: an error of the write is logged and answered as "not given", never thrown at the caller - except a deadlock / lock wait timeout (1213 / 1205), which ends the caller's whole transaction and is thrown.
 */
final class VipRewardGrant implements RewardGranter
{
    private readonly VipKind $kind;

    public function __construct()
    {
        $this->kind = new VipKind();
    }

    public function type(): string
    {
        return 'vip';
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return $this->kind->check($spec);
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        try {
            return $this->kind->grant($userId, $spec, $origin);
        } catch (\Illuminate\Database\QueryException $e) {
            // a deadlock or a lock wait timeout (1213 / 1205) rolled the WHOLE transaction of the caller back, not only this write:
            // answering "skipped" would let the caller go on over a dead transaction. It is thrown so the caller's own retry sees it.
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true)) {
                throw $e;
            }

            return $this->notGiven($userId, $spec, $origin, $e);
        } catch (\Illuminate\Database\DeadlockException $e) {
            // inside a caller's transaction Laravel throws DeadlockException (not a QueryException): same reason, same answer
            throw $e;
        } catch (\Throwable $e) {
            return $this->notGiven($userId, $spec, $origin, $e);
        }
    }

    private function notGiven(int $userId, RewardSpec $spec, GrantOrigin $origin, \Throwable $e): GrantOutcome
    {
        Log::error('VipRewardGrant: the vip reward was not given', ['user_id' => $userId, 'target' => $spec->target, 'origin' => $origin->value(), 'error' => $e->getMessage()]);

        return GrantOutcome::skipped(SkipReason::NoDuration);
    }

    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        return RevokeOutcome::cannotRevoke('a level reward vip is not taken back through the port');
    }

    public function labels(array $targets): array
    {
        return $this->kind->labels($targets);
    }
}
