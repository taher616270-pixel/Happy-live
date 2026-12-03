<?php

namespace Modules\Moment\Services;

use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\MomentUserGift;

/**
 * The moment's own record of a gift, written inside the send's transaction by the moment's gift route: the row under the post, and the coins it was
 * worth when it was sent (the ranking reads the coins, never a price list). Without the gifts there is no send, so there is no row.
 */
final class MomentGiftRecord
{
    /**
     * What the moment tells the gifts about itself (gift_place.moment): the ledger column of its id, who may be sent a gift there (the author, unless a block
     * stands between the two), and its own record of the gift, written inside the send. The general send and the moment's own gift route both end in write(),
     * so the coins count whichever way the gift came.
     */
    public static function declaration(): array
    {
        return [
            'id_column' => 'moent_id',
            'send_check' => fn (\App\Models\User $sender, int $momentId, int $toUid): ?\App\Models\User => self::receiver($sender, $momentId, $toUid),
            'send_record' => fn (\App\Models\User $sender, \App\Models\User $receiver, int $momentId, object $gift, int $number, string $source) => self::write($momentId, (int) $gift->id, (int) $sender->id, $number, self::coinsOf($gift, $number, $source)),
            'send_notify' => fn (\App\Models\User $sender, \App\Models\User $receiver, int $momentId, object $gift, int $number) => app(MomentNotifier::class)->gift($sender, $gift, $receiver, $momentId),
        ];
    }

    /** the most gifts one send may carry: 9e15, what JSON, JavaScript and the app hold exactly (owner rule 11-16) */
    public const MAX_NUMBER = 9_000_000_000_000_000;

    /** the word the gifts' send passes as the source when coins were charged */
    public const PAID_SOURCE = 'coins';

    /** the author, when this person may send a gift on this moment (MomentAccess), else null; both routes of a gift ask this, so neither is a way round the other */
    public static function receiver(\App\Models\User $sender, int $momentId, ?int $toUid = null): ?\App\Models\User
    {
        if (MomentAccess::refusal((int) $sender->id, $momentId) !== null) {
            return null;
        }
        $author = (int) DB::table('moment')->where('id', $momentId)->value('user_id');

        return $toUid !== null && $toUid !== $author ? null : \App\Models\User::query()->find($author);
    }

    /**
     * The coins a gift earns the moment: its price x its number when the sender paid in coins. A gift taken from the sender's bag spent no coins now (its
     * price was paid, or the gift was granted, when it came to the bag, and a bag can be filled for nothing), so it earns the moment no coins; the row under
     * the post and the notice are still there.
     */
    public static function coinsOf(object $gift, int $number, string $source): int
    {
        return $source === self::PAID_SOURCE ? (int) $gift->price * $number : 0;
    }

    public static function write(int $momentId, int $giftId, int $userId, int $number, int $coins): MomentUserGift
    {
        $row = MomentUserGift::create(['moment_id' => $momentId, 'gift_id' => $giftId, 'user_id' => $userId, 'num' => $number]);
        DB::table('f_moments__gift_values')->insert(['moment_id' => $momentId, 'user_id' => $userId, 'coins' => max(0, $coins), 'created_at' => now()]);
        MomentScores::keep($momentId, ['gift_coins' => max(0, $coins), 'gifts_n' => max(0, $number)]);

        return $row;
    }
}
