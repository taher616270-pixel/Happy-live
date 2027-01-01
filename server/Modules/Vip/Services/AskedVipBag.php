<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Models\User;
use App\Support\FeatureCalls;
use Modules\Vip\Contracts\VipBag;

/** The VipBag port answered by the `vip_bag.*` feature calls; with nobody answering, every step is a no-op (see the port). */
final class AskedVipBag implements VipBag
{
    public function stage(User $user, int $userVipId, int $level, array $types, int $days, string $receiveType): void
    {
        FeatureCalls::call('vip_bag.stage', null, $user, $userVipId, $level, $types, $days, $receiveType);
    }

    public function give(User $user, int $userVipId, int $level, array $types, string $receiveType, int $endsAt, bool $vipIsOn): void
    {
        FeatureCalls::call('vip_bag.give', null, $user, $userVipId, $level, $types, $receiveType, $endsAt, $vipIsOn);
    }

    public function putOnAll(User $user, int $userVipId): void
    {
        FeatureCalls::call('vip_bag.put_on_all', null, $user, $userVipId);
    }

    public function takeOffAll(int $userVipId, int $ownerId): void
    {
        FeatureCalls::call('vip_bag.take_off_all', null, $userVipId, $ownerId);
    }

    public function takeOffOthers(User $user, int $exceptUserVipId, array $types): void
    {
        FeatureCalls::call('vip_bag.take_off_others', null, $user, $exceptUserVipId, $types);
    }

    public function discardAll(int $userVipId, bool $onlyGranted = false): void
    {
        FeatureCalls::call('vip_bag.discard_all', null, $userVipId, $onlyGranted);
    }

    public function discardOf(int $userVipId, int $userId, string $receiveType): void
    {
        FeatureCalls::call('vip_bag.discard_of', null, $userVipId, $userId, $receiveType);
    }

    public function lockItems(int $userVipId): void
    {
        FeatureCalls::call('vip_bag.lock_items', null, $userVipId);
    }

    public function moveItems(int $userVipId, int $toUserId): void
    {
        FeatureCalls::call('vip_bag.move_items', null, $userVipId, $toUserId);
    }

    public function sweepExpired(): void
    {
        FeatureCalls::call('vip_bag.sweep_expired', null);
    }

    public function switchPrivilege(User $user, int $userVipId, int $level, int $type, bool $on): bool
    {
        return (bool) FeatureCalls::call('vip_bag.switch_privilege', false, $user, $userVipId, $level, $type, $on);
    }

    public function worn(User $user, int $type): ?object
    {
        return FeatureCalls::call('vip_bag.worn', null, $user, $type);
    }

    public function vipIcon(User $user): string
    {
        return (string) FeatureCalls::call('vip_bag.vip_icon', '', $user);
    }

    public function coloredName(User $user): string
    {
        return (string) FeatureCalls::call('vip_bag.colored_name', '', $user);
    }
}
