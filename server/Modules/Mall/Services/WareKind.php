<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Modules\Mall\Contracts\WareCatalog;
use Modules\Mall\Models\Pack;
use Modules\Mall\Support\Packs\PackGrant;
use Modules\Mall\Support\WareText;
use App\Rewards\Contracts\LocalizedRewardKind;

/**
 * The product as a reward kind of the Rewards feature: every product of the catalogue, the stopped ones too (a product switched off is hidden
 * from buyers, not from prizes: owner decision 2026-11-04), picked on the store's products screen and given through the store's pack engine.
 *
 * Only {@see \Modules\Mall\Providers\MallServiceProvider} names this class, and only from a callAfterResolving on the base's reward registry.
 *
 * The older base ports keep the same product until their last asker moves to Rewards (WareRewardGrant for RewardGrant: Levels, DailyPrize and
 * Tasks; the picker for RewardPickers: DailyPrize, Tasks, Levels, CP and the ranking form; the type for RewardTypes: the AdminPositions screens).
 */
final class WareKind implements LocalizedRewardKind
{
    public function key(): string
    {
        return 'ware';
    }

    /** the same name the products picker has always had on the reward screens */
    public function label(): string
    {
        return (string) __('wares');
    }

    /** the store answers while its switch is on, as every feature does (a closed store is not offered and pays nothing) */
    public function available(): bool
    {
        return FeatureSwitch::isOn('mall');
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
        return ['selectable' => app(WareCatalog::class)->picker(WareCatalog::PICK_ALL), 'field' => 'target1'];
    }

    /** a product that exists is payable, switched on or off; only a missing product (or a closed store) is a skip */
    public function check(RewardSpec $spec): ?SkipReason
    {
        if (! $this->available()) {
            return SkipReason::FeatureClosed;
        }
        $id = self::productId($spec->target);

        return $id !== null && app(WareCatalog::class)->exists($id) ? null : SkipReason::TargetMissing;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        if (($skip = $this->check($spec)) !== null) {
            return GrantOutcome::skipped($skip);
        }
        $ware = app(WareCatalog::class)->find((int) self::productId($spec->target));
        $user = User::query()->find($userId);
        if (! $ware || ! $user) {
            return GrantOutcome::skipped(SkipReason::TargetMissing);
        }

        // the pack engine stacks a product the user already holds onto the one pack (a second grant adds days, never a second row), and a
        // product held for good adds nothing: it answers false, and that one case is told apart so a payout does not count it as a loss
        if (app(PackGrant::class)->addWareToUser($user, $ware, $spec->duration->inDays() ?? 0, null, $origin->value())) {
            return GrantOutcome::granted();
        }

        return $this->holdsForGood($user, $ware) ? GrantOutcome::skipped(SkipReason::HeldForever) : GrantOutcome::skipped(SkipReason::NoDuration);
    }

    /** @param ?string $lang the reader's language: the name comes from the translation system in it; null keeps the default-language column */
    public function labels(array $targets, ?string $lang = null): array
    {
        // the same strict reading of a target as check() and grant(): a target that is no product number names no product
        $ids = [];
        foreach ($targets as $target) {
            if (($id = is_int($target) || is_string($target) ? self::productId($target) : null) !== null) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (app(WareCatalog::class)->findMany($ids) as $ware) {
            $out[$ware->id] = ['name' => $lang === null ? $ware->name : WareText::of($ware, 'name', $lang), ...self::pictures($ware)];
        }

        return $out;
    }

    public function labelsIn(array $targets, ?string $lang): array
    {
        return $this->labels($targets, $lang);
    }

    /**
     * The pictures a reward tile gets from a product: `image` is always a still an <img> can draw (the product's show_img, else a still img2);
     * a clip in img2 (svga, mp4 ...) is never the `image`, it travels as `media` (with the still as `badge`, which the event pages read as the still).
     *
     * @return array{image:string,badge?:string,media?:string}
     */
    public static function pictures(object $ware): array
    {
        $animated = fn (string $path): bool => preg_match('/\.(?:svga|mp4|webm|mov|json|lottie)(?:\?.*)?$/i', $path) === 1;
        $show = trim((string) ($ware->show_img ?? ''));
        $second = trim((string) ($ware->img2 ?? ''));
        $still = $show !== '' && ! $animated($show) ? $show : ($second !== '' && ! $animated($second) ? $second : '');
        if ($second !== '' && $animated($second)) {
            return $still === '' ? ['image' => '', 'media' => $second] : ['image' => $still, 'badge' => $still, 'media' => $second];
        }

        return ['image' => $still];
    }

    /**
     * The product a reward row points at: a whole positive number, as the row stores it (leading zeros and a trailing ".0" are the same number,
     * as for coins). "12.5", "1e3", " 7" and "12abc" are not products 12, 1000, 7 and 12: a number cast out of them would hand out another product.
     */
    public static function productId(int|string $target): ?int
    {
        if (is_int($target)) {
            return $target > 0 ? $target : null;
        }
        if (! preg_match('/^\d{1,18}(\.0+)?$/D', $target)) {
            return null;
        }

        return (int) $target > 0 ? (int) $target : null;
    }

    /** the pack engine's own test for "nothing to add": the user's pack of this product (not a VIP's) never ends */
    private function holdsForGood(User $user, object $ware): bool
    {
        return Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->whereNull('vip_user_id')->where('expire', 0)->exists();
    }
}
