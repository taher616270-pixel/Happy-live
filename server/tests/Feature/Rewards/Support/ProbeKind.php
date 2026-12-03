<?php

namespace Tests\Feature\Rewards\Support;

use App\Rewards\Contracts\RevocableKind;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A kind a test registers. It records every grant (user, target, days, the origin it was handed) and, so that a rollback has something to take
 * back, a grant writes to the database: it adds `$perGrant` to the counter column of the user (users.android_version, an int nobody reads here). `$behaviour` can skip or throw for a target.
 */
class ProbeKind implements RevocableKind
{
    /** @var list<array{0:int,1:int|string,2:?int,3:GrantOrigin}> */
    public array $granted = [];

    /** @var list<array{0:int,1:int|string|null,2:string}> */
    public array $revoked = [];

    /** @param  (Closure(RewardSpec):(?SkipReason))|null  $skipWhen  */
    public function __construct(
        private readonly string $key = 'probe',
        private readonly bool $on = true,
        private readonly array $notAt = [],
        private readonly ?Closure $skipWhen = null,
        private readonly ?Closure $throwWhen = null,
        private readonly mixed $days = null,
        private readonly int $perGrant = 1,
    ) {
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
        return $this->on;
    }

    public function offeredAt(string $surface): bool
    {
        return ! in_array($surface, $this->notAt, true);
    }

    public function isAmount(): bool
    {
        return false;
    }

    public function selectable(): ?array
    {
        return ['selectable' => 'X\Picker', 'field' => 'target9'] + ($this->days === null ? [] : ['days' => $this->days]);
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return $this->skipWhen ? ($this->skipWhen)($spec) : null;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }
        DB::table('users')->where('id', $userId)->increment('android_version', $this->perGrant);
        if ($this->throwWhen && ($this->throwWhen)($spec)) {
            throw new \RuntimeException('the kind failed after it wrote');
        }
        $this->granted[] = [$userId, $spec->target, $spec->duration->inDays(), $origin];

        return GrantOutcome::granted();
    }

    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        $this->revoked[] = [$userId, $target, $origin->value()];

        return RevokeOutcome::revoked(1);
    }

    public function labels(array $targets): array
    {
        return [];
    }
}

/** a probe that also says what a prize costs in coins (the cost it answers for every spec is `$cost`) */
class CostedProbeKind extends ProbeKind implements \App\Rewards\Contracts\CostedKind
{
    public function __construct(string $key, private readonly int $cost)
    {
        parent::__construct($key);
    }

    public function costCoins(RewardSpec $spec): int
    {
        return $this->cost;
    }
}
