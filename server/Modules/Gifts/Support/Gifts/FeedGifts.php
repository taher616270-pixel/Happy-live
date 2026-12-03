<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use App\Models\User;
use Closure;

/**
 * PORT FeedGifts - how a post of a place (the place registers its kind, see GiftPlaces) is paid a gift, without naming the gifts feature. The post has one author and
 * nobody on a mic; the gifts feature charges the sender (coins, or a gift he holds in his bag), credits the author's diamonds, writes
 * the ledger row and the level/ranking side effects, in ONE database transaction. The post's own row and its notification are the
 * caller's, handed in as callbacks.
 *
 * The gifts feature binds the real one; a base without it gets {@see NullFeedGifts}: {@see find()} answers null, so the caller
 * answers "gift does not exist" before anything is charged.
 *
 * A refusal the sender should read comes as {@see \Modules\Gifts\Exceptions\GiftNotSendableException}; too few coins as
 * {@see \Modules\Wallet\Exceptions\NotInfMoneyException}. Both are the base's, so a caller catches them without naming the gifts feature.
 */
interface FeedGifts
{
    /**
     * The gift a feed post is paid with, by id, switched on or off (a gift already in the sender's bag stays sendable; a switched-off gift is
     * refused for coins at the charge with a GiftNotSendableException). Returns the gift (id, name, type, price, vip_level, is_play, img,
     * show_img, show_img2, enable) or null when there is none. A lucky gift is returned like any other: the caller refuses it (type 6) before it sends.
     */
    public function find(int|string $giftId): ?object;

    /**
     * Pays `$gift` x `$number` from `$sender` to the post's author `$receiver`. `$type` is the client's payment hint (a gift held in the
     * bag is paid out of the bag). `$recordPostRow` runs after the charge and before the ledger write (the post's own row of the gift)
     * and receives the source the charge settled on; `$notify` runs once the money has committed and can fail without failing the send.
     *
     * @param  Closure(?string): void  $recordPostRow
     * @param  Closure(): void  $notify
     *
     * @throws \Modules\Gifts\Exceptions\GiftNotSendableException
     * @throws \Modules\Wallet\Exceptions\NotInfMoneyException
     */
    public function send(
        User $sender,
        object $gift,
        int $number,
        ?string $type,
        User $receiver,
        string $surface,
        int $postId,
        Closure $recordPostRow,
        Closure $notify,
        string $notifyFailureLogMessage,
        array $notifyFailureLogContext = [],
    ): void;
}
