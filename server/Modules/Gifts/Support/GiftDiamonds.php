<?php

namespace Modules\Gifts\Support;

use App\Support\FeatureCalls;

/**
 * What a gift does to its receiver's DIAMONDS, asked of the feature that owns diamonds (the agencies: a gift of 1000 coins is 1000
 * diamonds to the receiver, and whether they are exchangeable or a host's monthly earning depends on the receiver's agency).
 *
 * Every call is a plain-value FeatureCall; with no diamond owner installed nothing is credited, booked or logged and the gift still
 * goes through (the receiver's lifetime total_diamond_received, which the levels read, stays here with the gift). The owner registers:
 *
 *   diamonds.credit_gift(int[] $userIds, int $coins)                  in the gift's transaction: the receivers' diamond balances
 *   diamonds.book_gift_month(array $agencyByUser, int $coins, ?int $sentAt)  in the gift's transaction: the month bucket of the send time;
 *                                                                    user id => the agency id the receiver has now (0 = none)
 *   diamonds.book_gift_month_later(int $userId, int $coins, int $sentAt, int $agencyId) after the commit, queued and idempotent: the same bucket
 *   diamonds.log_gift(int[] $userIds, string $surface, int $coins, int $senderId)  the receivers' diamond ledger lines; $surface is a
 *                                                                      place's bucket (the word the place declared, its kind by default)
 */
final class GiftDiamonds
{
    public const CREDIT = 'diamonds.credit_gift';
    public const BOOK_MONTH = 'diamonds.book_gift_month';
    public const BOOK_MONTH_LATER = 'diamonds.book_gift_month_later';
    public const LOG = 'diamonds.log_gift';

    /** @param array<int, int> $userIds */
    public static function credit(array $userIds, int $coins): void
    {
        FeatureCalls::call(self::CREDIT, null, array_values($userIds), $coins);
    }

    /** @param array<int, int> $agencyByUser receiver id => agency id (0 = none) */
    public static function bookMonth(array $agencyByUser, int $coins, ?int $sentAt): void
    {
        FeatureCalls::call(self::BOOK_MONTH, null, $agencyByUser, $coins, $sentAt);
    }

    public static function bookMonthLater(int $userId, int $coins, int $sentAt, int $agencyId): void
    {
        FeatureCalls::call(self::BOOK_MONTH_LATER, null, $userId, $coins, $sentAt, $agencyId);
    }

    /** @param array<int, int> $userIds */
    public static function log(array $userIds, string $surface, int|float $coins, int $senderId): void
    {
        FeatureCalls::call(self::LOG, null, array_values($userIds), $surface, $coins, $senderId);
    }
}
