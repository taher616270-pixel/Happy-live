<?php

namespace Modules\Rewards\Tests\Support;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Modules\Rewards\Contracts\LocalizedRewardKind;

/** A kind that names its one item (7) in Arabic by default and in English when asked. */
final class LocalizedGizmoKind implements LocalizedRewardKind
{
    /** @var list<?string> the languages labelsIn() was asked for */
    public array $asked = [];

    public function key(): string
    {
        return 'speaker';
    }

    public function label(): string
    {
        return 'Label speaker';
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
        return ['selectable' => 'X\Picker', 'field' => 'target9'];
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        return (int) $spec->target === 7 ? null : SkipReason::TargetMissing;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        return GrantOutcome::granted();
    }

    public function labels(array $targets): array
    {
        return [7 => ['name' => 'سبعة', 'image' => 'seven.png']];
    }

    public function labelsIn(array $targets, ?string $lang): array
    {
        $this->asked[] = $lang;

        return [7 => ['name' => $lang !== null && strtolower($lang) !== 'ar' ? 'Seven' : 'سبعة', 'image' => 'seven.png']];
    }
}
