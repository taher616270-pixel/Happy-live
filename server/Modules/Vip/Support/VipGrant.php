<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

use App\Models\User;

/**
 * PORT VipGrant (#1276): how the base GIVES a user a VIP level, or takes a level it gave back (the admin tools, the event / reward
 * distributors ... through UserCommon::addVipToUser / removeVipFromUser) without naming the VIP feature. The VIP feature binds the
 * real grant; the store's PackGrant is only for wares and packs.
 *
 * MONEY-adjacent (it writes users_vips and the level's packs). The implementation owns its transaction and rolls back on failure.
 * `$vip` is the feature's own OVip: the base never types it.
 */
interface VipGrant
{
    /** Gives the VIP level. false = not granted (no usable duration, the write failed and was rolled back, or no VIP feature). */
    public function addVipToUser(User $user, object $vip, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $vip_gift_message = null, $vip_img = null): bool;

    /** Takes back the level `$id` that `$receiveType` gave. */
    public function removeVipFromUser(User $user, $id, $receiveType);
}
