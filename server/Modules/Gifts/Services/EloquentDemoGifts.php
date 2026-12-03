<?php

namespace Modules\Gifts\Services;

use App\Models\User;
use Modules\Gifts\Support\Gifts\DemoGifts;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Modules\Gifts\Entities\Gift;

/**
 * The gifts' answer to the DemoGifts port: the live sequence (coin log, the sender's coins down, the ledger row through SendGiftService)
 * with the rankings feed switched off.
 */
final class EloquentDemoGifts implements DemoGifts
{
    public function pick(): ?object
    {
        return Gift::query()
            ->where('price', '>', 0)
            ->where('type', '!=', 6) // never a lucky gift (the normal send path refuses type 6)
            ->orderBy('enable')      // enable: 1=enabled, 2=disabled -> ascending prefers an enabled gift
            ->orderBy('price')
            ->first();
    }

    public function recordGift(User $sender, object $gift, int $number, int $total, User $receiver, string $kind, int $placeId, array $columns = []): void
    {
        // Faithful live sequence of a normal send: UpdateUserWhenSendGift::send (the wallet's debit: history + ledger line, coin_balance>=total guard) -> gift_logs row.
        (new UpdateUserWhenSendGift())->send($total, $sender, $gift->name);

        $batchKey = (new SendGiftService())->send(
            GiftContext::at($kind, $placeId, $columns, feedsRankings: false),
            $gift,
            $number,
            $sender,
            new EloquentCollection([$receiver]),
            totalPrice: $total
        );

        (new UpdateUserWhenSendGift())->awardSent($sender, $total, $batchKey);
    }
}
