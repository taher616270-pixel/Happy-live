<?php

namespace Modules\Levels\Tests\Support;

use App\Rewards\Contracts\RewardKind;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;

/**
 * A kind served by a fake owner for the level reward tests: the level jobs pay through the engine (Rewards::give), so the owners' kinds are what a test
 * replaces. `$onGrant` is told every item the kind is asked to give (type, user, target, days, origin) and answers the outcome.
 */
final class LevelRewardKinds implements RewardKind
{
    /** @param  \Closure(string, int, int|string, ?int, string): GrantOutcome  $onGrant */
    public function __construct(private readonly string $key, private readonly \Closure $onGrant)
    {
    }

    /** the engine of the container with these types served by fakes (the real vip and ware kinds are not asked) */
    public static function bind(object $app, \Closure $onGrant, string ...$types): void
    {
        $kinds = new RewardKinds();
        $kinds->register(new \Modules\Wallet\Services\Rewards\CoinsKind());
        foreach ($types as $type) {
            $kinds->register(new self($type, $onGrant));
        }
        // the older ports list kinds too (a legacy kind for every type they know): the test serves its own types and nothing else
        $app->instance(\App\Services\Rewards\RewardGrant::class, new \App\Services\Rewards\RewardGrant());
        $app->instance(\App\Support\Rewards\RewardPickers::class, new \App\Support\Rewards\RewardPickers());
        $app->instance(RewardKinds::class, $kinds);
        $app->instance(Rewards::class, new Rewards($kinds));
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
        return true;
    }

    public function offeredAt(string $surface): bool
    {
        return true;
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
        return null;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return ($this->onGrant)($this->key, $userId, $spec->target, $spec->duration->inDays(), $origin->value());
    }

    public function labels(array $targets): array
    {
        return [];
    }
}
