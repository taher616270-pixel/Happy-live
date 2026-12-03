<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use App\Models\User;
use Modules\Gifts\Support\Gifts\FeedGifts;
use Closure;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Enums\GiftSourceType;

/**
 * The gifts feature's answer to the FeedGifts port: the one-receiver send of a moment or a reel. The gift is looked up with the
 * columns the send reads, and paid through FeedGiftSendService (the lock order, the transaction and the after-commit guard are its).
 */
final class EloquentFeedGifts implements FeedGifts
{
    public function find(int|string $giftId): ?object
    {
        return Gift::query()->select([
            'id',
            'name',
            'type',
            'price',
            'vip_level',
            'is_play',
            'img',
            'show_img',
            'show_img2',
            'enable',
        ])->where('id', $giftId)->first();
    }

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
    ): void {
        (new FeedGiftSendService())->send(
            $sender,
            $gift,
            $number,
            $type,
            $receiver,
            fn ($sourceType) => GiftContext::at($surface, $postId, coinSource: $sourceType === GiftSourceType::GIFT ? GiftSourceType::GIFT : null),
            app(UpdateUserWhenSendGift::class),
            fn ($source) => $recordPostRow($source instanceof \BackedEnum ? $source->value : $source),
            $notify,
            $notifyFailureLogMessage,
            $notifyFailureLogContext,
        );
    }
}
