<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Modules\Gifts\Support\Gifts\GiftBag;
use Modules\Gifts\Support\Gifts\GiftCatalogue;
use Modules\Rewards\Contracts\RewardKind;

/**
 * The gift as a reward kind of the Rewards feature (key `gift`): picked from the gift catalogue and given as one unit in the bag of the
 * receiver for the days the reward says (no days: for good). A gift the admin switched off still goes into the bag; only a deleted one
 * is refused. The feature that pays a prize asks Rewards, never the gifts by name.
 *
 * Only {@see \Modules\Gifts\Providers\GiftsServiceProvider} names this class, from a callAfterResolving on Rewards' registry: a server
 * without Rewards never loads it (it needs Rewards' interface) and the gifts run as before.
 */
final class GiftRewardKind implements RewardKind
{
    public const KEY = 'gift';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return (string) __('gift');
    }

    public function available(): bool
    {
        return FeatureSwitch::isOn('gifts') && app(GiftCatalogue::class)->installed();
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
        return ['selectable' => app(GiftCatalogue::class)->selectableClass(), 'field' => 'target_gift', 'days' => true];
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        if (! $this->available()) {
            return SkipReason::FeatureClosed;
        }
        $id = self::giftId($spec->target);

        return $id !== null && app(GiftCatalogue::class)->find($id) !== null ? null : SkipReason::TargetMissing;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }
        app(GiftBag::class)->grant([[
            'user_id' => $userId,
            'gift_id' => (int) self::giftId($spec->target),
            'quantity' => 1,
            'expire' => $spec->duration->inDays() ?? 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        return GrantOutcome::granted();
    }

    public function labels(array $targets): array
    {
        $ids = [];
        foreach ($targets as $target) {
            if (($id = is_int($target) || is_string($target) ? self::giftId($target) : null) !== null) {
                $ids[] = $id;
            }
        }
        $out = [];
        foreach ($ids === [] ? [] : app(GiftCatalogue::class)->findMany($ids) as $id => $gift) {
            $out[$id] = ['name' => $gift->name ?? null, 'image' => $gift->img ?? null];
        }

        return $out;
    }

    /** the gift a reward row points at: a whole positive number as the row stores it; "12abc" or "1e3" name no gift */
    private static function giftId(int|string $target): ?int
    {
        if (is_int($target)) {
            return $target > 0 ? $target : null;
        }
        if (! preg_match('/^\d{1,18}(\.0+)?$/D', $target)) {
            return null;
        }

        return (int) $target > 0 ? (int) $target : null;
    }
}
