<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Rewards\Contracts\RewardKind;
use App\Services\Rewards\RewardGrant;
use App\Support\Rewards\RewardPickers;

/**
 * The one list of reward kinds. The feature that owns a kind registers it from its provider
 * (`$this->callAfterResolving(RewardKinds::class, fn (RewardKinds $kinds) => $kinds->register(new SomeKind()))`).
 *
 * Kinds that the owners still register in the older base ports (RewardGrant for the grant, RewardPickers for the screen) are listed too,
 * through {@see LegacyKind}, so one list serves every reward screen while the owners move over. A native registration of the same key wins.
 * One key belongs to one class: another class taking a key is a LogicException at boot; the same class again replaces quietly.
 * A kind nobody registered is a {@see NullRewardKind}: the caller never asks whether the owner is installed.
 */
final class RewardKinds
{
    /** @var array<string,RewardKind> */
    private array $kinds = [];

    public function register(RewardKind $kind): void
    {
        $key = $kind->key();
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException("not a reward kind: {$key}");
        }
        if (isset($this->kinds[$key]) && $this->kinds[$key]::class !== $kind::class) {
            throw new \LogicException("reward kind '{$key}' is already served by " . $this->kinds[$key]::class . ' (second registration by ' . $kind::class . ')');
        }
        $this->kinds[$key] = $kind;
    }

    /** every kind known on this server, available or not */
    public function all(): array
    {
        $all = $this->kinds;
        foreach (array_unique(array_merge(array_keys(app(RewardPickers::class)->all()), array_keys(app(RewardGrant::class)->registered()))) as $type) {
            $all[$type] ??= new LegacyKind($type);
        }

        return $all;
    }

    /** a kind nobody serves is a {@see NullRewardKind}: not available, grants nothing */
    public function for(string $key): RewardKind
    {
        return $this->all()[$key] ?? new NullRewardKind($key);
    }

    /** does this kind belong on this surface: the kind allows it and the surface's owner did not exclude it */
    public function offers(RewardKind $kind, string $surface): bool
    {
        return $kind->offeredAt($surface) && ! app(RewardSurfaces::class)->excludes($surface, $kind->key());
    }

    /**
     * the kinds the admin can offer on a surface, in registration order: available on this server, allowed there, and with a way to name
     * the prize (a typed amount or an item screen: a kind that is only paid, never picked, is not a choice on a form)
     */
    public function offeredAt(string $surface): array
    {
        return array_filter($this->all(), fn (RewardKind $k) => $k->available() && $this->offers($k, $surface) && ($k->isAmount() || $k->selectable() !== null));
    }
}
