<?php

namespace Modules\Rewards\Tests\Support;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Modules\Rewards\Contracts\RewardKind;

/**
 * A kind a test registers: one item (7), it records every grant it was handed, and it can be closed or kept off some surfaces. Its picker
 * says nothing about days unless the test gives `$days` (what the kind answers under `days`: false is "my item has its own duration").
 */
final class GizmoKind implements RewardKind
{
    /** `$days` not given: the picker has no `days` key at all */
    public const UNDECLARED = '__undeclared__';

    /** @var list<array{0:int,1:int|string,2:?int,3:string}> user, target, days, origin */
    public array $granted = [];

    public function __construct(private readonly string $key = 'gizmo', private readonly bool $on = true, private readonly array $not = [], private readonly mixed $days = self::UNDECLARED)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'Label ' . $this->key;
    }

    public function available(): bool
    {
        return $this->on;
    }

    public function offeredAt(string $surface): bool
    {
        return ! in_array($surface, $this->not, true);
    }

    public function isAmount(): bool
    {
        return false;
    }

    public function selectable(): ?array
    {
        return ['selectable' => 'X\\Picker', 'field' => 'target9'] + ($this->days === self::UNDECLARED ? [] : ['days' => $this->days]);
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return (int) $spec->target === 7 ? null : SkipReason::TargetMissing;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }
        $this->granted[] = [$userId, $spec->target, $spec->duration->inDays(), $origin->value()];

        return GrantOutcome::granted();
    }

    public function labels(array $targets): array
    {
        return [7 => ['name' => 'Seven', 'image' => null]];
    }
}
