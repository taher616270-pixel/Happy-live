<?php

declare(strict_types=1);

namespace Modules\Mall\Support\Packs;

use App\Models\User;

/**
 * PORT PackGrant (W6 U2): how the base GIVES a user an item or a VIP level (the admin tools, the event/reward distributors,
 * the shop's gift paths: ~125 callers of the UserCommon::add*ToUser family) without naming the store or VIP features.
 *
 * The callers ask this port directly (UserCommon no longer forwards). The store binds the real grant (the
 * 450-line engine UserCommon used to carry: duration rules, couple-slots cards, stacking, wear-on-receive, notification);
 * VIP's createUserVip is reached through it. A base without them binds {@see NullPackGrant}: nothing is ever written.
 *
 * Duration rule the implementation keeps (product decision): an `expire` of 0/absent on a ware that has no duration of its own is
 * the product default and logs a warning; there is no "forever" by accident.
 *
 * `$vip` / `$ware` are the feature's own models (OVip / Ware); the base never types them.
 */
interface PackGrant
{

    /** Deletes the packs `$receiveType` gave for target `$id` of ware type `$type`. */
    public function removeEventsWareFromUser(User $user, $id, $receiveType, $type);

    /** @return mixed the pack, or false when skipped */
    public function addWareToUser(User $user, object $ware, $expire, $sender = null, $receiveType = null, $sendNotification = 1, array $packAttributes = []);

    /** @return mixed the pack, or false when skipped */
    public function addEvintsWareToUser(User $user, object $ware, $expir, $sender = null, $receiveType = null, $isUsed = null, $feature = null, $message = null);

}
