<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Modules\Mall\Contracts\VipBag;
use App\Models\User;

/** A base without the bag: a VIP level carries no items. Nothing is written, nothing is worn, nothing is held. */
final class NullVipBag implements VipBag
{
    public function wearable(int $type): bool
    {
        return false;
    }

    public function stage(User $user, int $userVipId, int $level, array $types, int $days, string $receiveType): void
    {
    }

    public function give(User $user, int $userVipId, int $level, array $types, string $receiveType, int $endsAt, bool $vipIsOn): void
    {
    }

    public function putOnAll(User $user, int $userVipId): void
    {
    }

    public function takeOffAll(int $userVipId, int $ownerId): void
    {
    }

    public function takeOffOthers(User $user, int $exceptUserVipId, array $types): void
    {
    }

    public function discardAll(int $userVipId, bool $onlyGranted = false): void
    {
    }

    public function discardOf(int $userVipId, int $userId, string $receiveType): void
    {
    }

    public function lockItems(int $userVipId): void
    {
    }

    public function moveItems(int $userVipId, int $toUserId): void
    {
    }

    public function sweepExpired(): void
    {
    }

    public function switchPrivilege(User $user, int $userVipId, int $level, int $type, bool $on): bool
    {
        return false;
    }

    public function worn(User $user, int $type): ?object
    {
        return null;
    }

    public function vipIcon(User $user): string
    {
        return '';
    }

    public function coloredName(User $user): string
    {
        return '';
    }
}
