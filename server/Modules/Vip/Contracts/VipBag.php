<?php

declare(strict_types=1);

namespace Modules\Vip\Contracts;

use App\Models\User;

/**
 * PORT VipBag: what the VIP asks of the store its level items go into (frame, entrance, bubble ...). The VIP never names a pack, the wear
 * service or the store's readers: it asks here with plain ids. The answer comes from whichever feature owns the bag through the
 * `vip_bag.*` feature calls ({@see \Modules\Vip\Services\AskedVipBag}); with nobody answering (no store, or the store switched off)
 * the level is bought, switched on and off and handed over exactly the same, and nothing is put in any bag: nothing is written,
 * nothing is worn, the privilege settings list is empty.
 */
interface VipBag
{
    /** the level's items are put in the bag, waiting for the VIP to start */
    public function stage(User $user, int $userVipId, int $level, array $types, int $days, string $receiveType): void;

    public function give(User $user, int $userVipId, int $level, array $types, string $receiveType, int $endsAt, bool $vipIsOn): void;

    public function putOnAll(User $user, int $userVipId): void;

    public function takeOffAll(int $userVipId, int $ownerId): void;

    public function takeOffOthers(User $user, int $exceptUserVipId, array $types): void;

    public function discardAll(int $userVipId, bool $onlyGranted = false): void;

    public function discardOf(int $userVipId, int $userId, string $receiveType): void;

    public function lockItems(int $userVipId): void;

    public function moveItems(int $userVipId, int $toUserId): void;

    public function sweepExpired(): void;

    public function switchPrivilege(User $user, int $userVipId, int $level, int $type, bool $on): bool;

    public function worn(User $user, int $type): ?object;

    public function vipIcon(User $user): string;

    public function coloredName(User $user): string;
}
