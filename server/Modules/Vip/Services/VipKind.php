<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Models\User;
use App\Rewards\Contracts\CostedKind;
use App\Rewards\Contracts\RevocableKind;
use App\Rewards\Contracts\RewardKind;
use App\Rewards\RewardContext;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RevokeOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Admin\Selectables\OVips;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Support\VipDuration;

/**
 * The VIP level as a reward kind (key `vip`): the ONE way a level is given as a reward, and taken back. It sits on top of
 * VipCommon::createUserVip (the one place a level is written) and replaces the three ways that existed: the reward granter
 * (VipRewardGrant), the prize kind's grant (VipPrizeKind) and the VipGrant port's write (EloquentVipGrant). Those now delegate here
 * until the callers move to Rewards::give (P3 of the rewards engine plan).
 *
 * A BOUGHT level (Api\VipService) is a purchase, not a reward: it stays out of the engine, with its charge.
 *
 * It never swallows: a bad item or no usable duration is a Skipped outcome, a database error is the exception (the engine's transaction
 * takes the call back). A grant is born unopened (the clock starts at the first use), whoever gives it. Without a payment name
 * (RewardContext::key) every call writes one more level (that is how a level extends); the engine's name makes it once.
 */
final class VipKind implements RewardKind, RevocableKind, CostedKind
{
    public const KEY = 'vip';

    /**
     * Origins whose caller tells the winner itself: the ranking sends its own notice, so its VIP prize adds no official message and no push of
     * its own (owner decision 2026-11-04). Every other surface keeps the VIP's own message, as it always had.
     */
    private const CALLER_TELLS_THE_WINNER = ['gift-ranking'];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return (string) __('vips');
    }

    public function available(): bool
    {
        return FeatureSwitch::ownerOn('vip');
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
        return ['selectable' => OVips::class, 'field' => 'target2', 'days' => true];
    }

    public function check(RewardSpec $spec): ?SkipReason
    {
        $vip = self::level($spec->target);
        if ($vip === null) {
            return SkipReason::TargetMissing;
        }

        // the reward's own days, else the level's own duration: a level with neither cannot be given (grant() refuses it the same way)
        return VipDuration::vipDaysOrNull($vip, $spec->duration->inDays()) === null ? SkipReason::NoDuration : null;
    }

    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
    {
        $vip = self::level($spec->target);
        $user = User::query()->find($userId);
        if ($vip === null || $user === null) {
            return GrantOutcome::skipped(SkipReason::TargetMissing);
        }

        $ctx = RewardContext::of($origin);
        $send = in_array($origin->value(), self::CALLER_TELLS_THE_WINNER, true) ? 0 : 1;

        if (self::give($user, $vip, $spec->duration->inDays(), $origin->value(), null, $send, $ctx?->message, $ctx?->image)) {
            return GrantOutcome::granted();
        }

        // false is "no usable duration": nothing was written, and it is said
        Log::error('VipKind: the vip reward was not given', ['user_id' => $userId, 'vip_id' => $vip->id, 'origin' => $origin->value()]);

        return GrantOutcome::skipped(SkipReason::NoDuration);
    }

    /**
     * Write the level: the reward's own days when real, else the level's own duration. false = no usable duration (nothing written). A database
     * error is thrown, never answered false: the write runs inside a transaction of its own (a savepoint under the engine's), and the helper
     * re-throws inside one.
     */
    public static function give(User $user, object $vip, ?int $days, string $receiveType, ?bool $isUsed = null, int $sendNotification = 1, ?string $message = null, ?string $image = null): bool
    {
        $days = VipDuration::vipDaysOrNull($vip, $days);
        if ($days === null) {
            return false;
        }

        $written = false;
        // no `return` out of this closure to report a refusal: a return from DB::transaction commits. The answer is read after it.
        DB::transaction(function () use ($vip, $user, $days, $receiveType, $isUsed, $sendNotification, $message, $image, &$written) {
            $written = VipCommon::createUserVip($vip, $user, $days, null, '', 1, 0, 0, $receiveType, $isUsed, $sendNotification, $message, $image);
        });

        return $written;
    }

    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome
    {
        $user = User::query()->find($userId);
        if ($user === null) {
            return RevokeOutcome::nothingToRevoke();
        }

        $rows = UserVip::query()->where('user_id', $userId)->where('receive_type', $origin->value())
            ->when($target !== null, fn ($q) => $q->where('vip_id', (int) $target))
            ->orderBy('id')->pluck('vip_id')->all();
        if ($rows === []) {
            return RevokeOutcome::nothingToRevoke();
        }

        // one row goes per call (the helper takes the first that matches), so a level given twice under one origin is called twice
        DB::transaction(function () use ($user, $rows, $origin) {
            foreach ($rows as $vipId) {
                VipCommon::removeVipFromUser($user, $vipId, $origin->value());
            }
        });

        return RevokeOutcome::revoked(count($rows));
    }

    /**
     * What a prize of this level costs the platform, in coins: the level's price for its own duration, pro rata for the days given (a level
     * with no price or no duration of its own is 0). The result is rounded UP: a cost is never recorded below what left (owner rule: any
     * outflow is a cost). The price (a bigint column: whole coins) is read as a decimal string and the proportion is done in
     * integers, so no float touches the division.
     */
    public function costCoins(RewardSpec $spec): int
    {
        $vip = self::level($spec->target);
        if ($vip === null) {
            return 0;
        }
        $own = VipDuration::vipDays($vip);
        $days = VipDuration::vipDaysOrNull($vip, $spec->duration->inDays());
        $scaled = bcmul(number_format(max(0.0, (float) $vip->price), 4, '.', ''), '10000', 0);
        if ($own === null || $days === null || bccomp($scaled, '0') <= 0) {
            return 0;
        }
        $top = bcmul($scaled, (string) $days);
        $bottom = bcmul((string) $own, '10000');

        // ceil(top / bottom) in integers
        return (int) bcdiv(bcadd($top, bcsub($bottom, '1')), $bottom, 0);
    }

    public function labels(array $targets): array
    {
        $out = [];
        $vips = OVip::query()->whereIn('id', array_map('intval', $targets))->get();
        $icons = VipPackageRewardKind::levelIcons($vips->pluck('level')->all());
        foreach ($vips as $vip) {
            $out[$vip->id] = VipPackageRewardKind::describe($vip, $icons[(int) $vip->level] ?? null);
        }

        return $out;
    }

    /** the level a reward row points at: a whole positive number as the row stores it */
    private static function level(int|string $target): ?OVip
    {
        $id = is_int($target) ? $target : (preg_match('/^\d{1,18}(\.0+)?$/D', $target) === 1 ? (int) $target : 0);

        return $id > 0 ? OVip::query()->find($id) : null;
    }
}
