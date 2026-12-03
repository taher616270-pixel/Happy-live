<?php

declare(strict_types=1);

namespace Modules\Mall\Contracts;

/**
 * PORT (bag): what a user OWNS of one kind of product, for a feature that lets him use it somewhere else.
 * That feature asks this port and never reads the wares or the packs itself. The bag binds the real one from its provider; a base
 * without it binds NullOwnedWares: nothing is held, nothing starts, nothing is revoked, and a grant is refused.
 *
 * Owner decision 11-03: the duration of what a user owns starts at its FIRST USE (start()); only an item a feature grants itself
 * (grantOwn(), an upload) starts running at once. Nothing here wears an item, writes a user column, moves coins or broadcasts.
 *
 * Held item shape: ['pack_id' => int, 'ware_id' => int, 'name' => ?string, 'image' => ?string, 'expires_at' => ?int, 'days' => int,
 * 'source' => 'shop'|'upload'|'gift'|'reward', 'images' => ['show_img' => ?string, 'img2' => ?string]]. images are the product's raw pictures
 * (an item with an open and a locked picture keeps them there); image stays the product's one picture (show_img). expires_at: null = not started yet, 0 = held for good (old data), else the unix end.
 */
interface OwnedWares
{
    public const SOURCE_SHOP = 'shop';

    public const SOURCE_UPLOAD = 'upload';

    public const SOURCE_GIFT = 'gift';

    public const SOURCE_REWARD = 'reward';

    /**
     * What the user holds of this type right now, newest pack first. An ended pack is not returned; one never started is (its time has not run).
     *
     * @return list<array{pack_id:int, ware_id:int, name:?string, image:?string, images:array{show_img:?string, img2:?string}, expires_at:?int, days:int, source:string}>
     */
    public function heldBy(int $userId, int $type): array;

    /**
     * What each of these users holds of this type, in one query: [userId => the same items heldBy answers, newest first]. A user who holds nothing
     * is not in the answer. For a list (a page of rooms) that shows what each owner holds without asking one by one.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, list<array{pack_id:int, ware_id:int, name:?string, image:?string, images:array{show_img:?string, img2:?string}, expires_at:?int, days:int, source:string}>>
     */
    public function heldByMany(array $userIds, int $type): array;

    /**
     * The image of each pack that is still held, by pack id, in one query: for a list of rooms or users that shows what each holds without
     * asking one by one. A pack is answered only when it is of this $type AND belongs to the user the caller expects (a pack id alone proves
     * nothing: the caller read it from a stored pointer or an input); another user's, an ended, removed or missing pack is not in the answer.
     *
     * @param  array<int, int>  $ownerByPack  pack id => the user who must own it
     * @return array<int, ?string>
     */
    public function imagesOfHeld(array $ownerByPack, int $type): array;

    /**
     * The first use of a pack: starts its duration (now + days) when it has not started; a started one answers its data and writes nothing.
     * null when the pack is not the user's, has ended, does not exist, or its type is not one the store knows.
     *
     * @return array{pack_id:int, ware_id:int, image:?string, images:array{show_img:?string, img2:?string}, expires_at:int}|null
     */
    public function start(int $userId, int $packId): ?array;

    /**
     * Gives the user an item the feature made itself (an upload): a hidden product the store never lists, and a pack whose duration runs
     * from now. Returns the pack id. It takes no payment: the caller charges first, in the same transaction, so a failure takes both back.
     *
     * @throws \InvalidArgumentException when $days is not a whole number of days of at least 1 (within the maximum), $image or $name is empty or
     *         longer than 255, $image is not a plain relative file path (no scheme, no `..`, no leading slash or backslash, no control or markup
     *         characters), the user does not exist or is deleted or $type is not a type the store knows (nothing is written)
     * @throws \LogicException on a base without the bag, or when the caller has no transaction open (nothing is written)
     */
    public function grantOwn(int $userId, int $type, string $image, string $name, int $days): int;

    /**
     * The admin takes away an item a user put there himself (get_type 5, see grantOwn): its time ends now, the row stays. false when it does not
     * exist, is not such an item (a bought, gifted or VIP pack is never ended through here) or had already ended (also the second time).
     */
    public function revoke(int $packId): bool;
}
