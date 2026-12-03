<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use App\Support\Rewards\RewardPickers;
use App\Rewards\Contracts\RewardKind;

/**
 * A kind its owner still registers in the older base ports: the grant in RewardGrant, the screen in RewardPickers. Rewards lists and
 * grants it exactly as the owner built it; the owner moves to RewardKinds when it likes, and this wrapper then disappears for that key.
 */
final class LegacyKind implements RewardKind
{
    public function __construct(private readonly string $type)
    {
    }

    public function key(): string
    {
        return $this->type;
    }

    public function label(): string
    {
        $label = app(RewardPickers::class)->for($this->type)['label'] ?? $this->type;

        return (string) __($label);
    }

    /**
     * Served here and now: registered in a base port AND the feature that owns the registering class (the granter, the picker) is switched on.
     * The two ports hand out what a feature registered without asking its switch, so the question is asked here: a closed owner's kind is not
     * offered, not payable and not given, as when its calls answered through FeatureCalls.
     */
    public function available(): bool
    {
        $granter = app(RewardGrant::class)->registered()[$this->type] ?? null;
        $picker = app(RewardPickers::class)->for($this->type);
        if ($granter === null && $picker === null) {
            return false;
        }
        foreach ([$granter, $picker['selectable'] ?? null] as $class) {
            if (is_string($class) && FeatureSwitch::classOff($class)) {
                return false;
            }
        }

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
        $picker = app(RewardPickers::class)->for($this->type);

        return $picker === null ? null : ['selectable' => $picker['selectable'], 'field' => $picker['field']];
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return $this->available() ? app(RewardGrant::class)->for($this->type)->check($spec) : SkipReason::FeatureClosed;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return $this->available() ? app(RewardGrant::class)->for($this->type)->grant($userId, $spec, $origin) : GrantOutcome::skipped(SkipReason::FeatureClosed);
    }

    public function labels(array $targets): array
    {
        return app(RewardGrant::class)->for($this->type)->labels($targets);
    }
}
