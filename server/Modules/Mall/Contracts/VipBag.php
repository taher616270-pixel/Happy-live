<?php

declare(strict_types=1);

namespace Modules\Mall\Contracts;

use App\Models\User;

/**
 * PORT VipBag: what the VIP asks of the bag its items go into. A VIP level carries store items (frame, entrance, bubble ...) that are
 * written as packs of the user's bag, worn through the bag's one writer and taken off with it; the VIP never names a pack, the wear
 * service or the bag's readers, it asks here with plain ids. The Inventory feature binds the real one; a base without it binds
 * {@see \Modules\Mall\Support\NullPorts\NullVipBag}: the level is bought, switched on and off and handed over exactly the same, and nothing is
 * put in any bag (no item is written, nothing is worn, the privilege settings list is empty).
 *
 * Every write is called INSIDE the VIP's own transaction, after the owner's users row is locked (the order every writer of what a user
 * wears takes: users first, then packs).
 *
 * `$userVipId` is the subscription (users_vips.id) the items belong to; `$receiveType` is the tag the items carry
 * ("<how the user got the VIP>-<level>").
 */
interface VipBag
{
    /** Is this ware type something a user puts ON (so it goes through wear / unwear), as opposed to a privilege flag? */
    public function wearable(int $type): bool;

    /**
     * #700: the items of the level a user can wear, written as UNOPENED packs of the subscription (`days` = its whole length, no end yet:
     * the clock starts with the VIP). One ware per type of `$types` (the privilege types of the level).
     *
     * @param list<int> $types
     */
    public function stage(User $user, int $userVipId, int $level, array $types, int $days, string $receiveType): void;

    /**
     * A subscription that was switched on: the level's items live exactly until `$endsAt` (a timestamp). An item already staged for the
     * subscription is opened, a missing one is written; each follows `$vipIsOn` through the one wear writer.
     *
     * @param list<int> $types
     */
    public function give(User $user, int $userVipId, int $level, array $types, string $receiveType, int $endsAt, bool $vipIsOn): void;

    /** The main button ON: every item of the subscription that still holds its item goes on (worn types through the writer, flags switched on). */
    public function putOnAll(User $user, int $userVipId): void;

    /** The main button OFF: every item of the subscription that is on goes off, and what the bag still has on shows again. */
    public function takeOffAll(int $userVipId, int $ownerId): void;

    /**
     * #630: what an EARLIER subscription of this user still has on, for the given types, goes off (the new one takes its place).
     *
     * @param list<int> $types
     */
    public function takeOffOthers(User $user, int $exceptUserVipId, array $types): void;

    /** The subscription is deleted: its items go with it (`$onlyGranted` = only the ones the VIP gave, get_type 1). */
    public function discardAll(int $userVipId, bool $onlyGranted = false): void;

    /** A reward of this kind is taken back: only the items it gave to this user. */
    public function discardOf(int $userVipId, int $userId, string $receiveType): void;

    /** Hand-over step 1: lock the subscription's items (called before the subscription row is written). */
    public function lockItems(int $userVipId): void;

    /** Hand-over step 2: the items go with the subscription to its new owner. */
    public function moveItems(int $userVipId, int $toUserId): void;

    /** Items whose time is over, anywhere in the bag, are swept (the purchase transaction does it before it grants). */
    public function sweepExpired(): void;

    /**
     * The user's own ON/OFF of one privilege item of his subscription. False = he holds no such item (switching off: none that is on).
     */
    public function switchPrivilege(User $user, int $userVipId, int $level, int $type, bool $on): bool;

    /** The pack the user wears of this ware type (its `expire` and `target_id` are read), or null. */
    public function worn(User $user, int $type): ?object;

    /** The VIP badge image he wears ('' when none). */
    public function vipIcon(User $user): string;

    /** The coloured-name colour he is entitled to ('' when none). */
    public function coloredName(User $user): string;
}
