<?php

namespace Modules\AgencyApp\Services\Diamonds;

use App\Models\User;
use App\Support\AfterCommit;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\AgencyApp\Enum\UserDiamondLogType;
use Modules\AgencyApp\Helpers\UserDiamondLogHelper;
use Modules\AgencyApp\Jobs\IncreaseDiamondJob;

/**
 * What a gift does to its receiver's diamonds, answered for the gifts feature (it asks through plain-value FeatureCalls and names no
 * wallet or agency class): a gift of 1000 coins is 1000 diamonds to the receiver, exchangeable when the receiver has no agency and a
 * host's monthly earning (the agency's) when he has one. The gifts feature keeps the receiver's lifetime total_diamond_received, which
 * the levels read; everything below is the diamonds' own.
 *
 * Calls: diamonds.credit_gift, diamonds.book_gift_month, diamonds.book_gift_month_later, diamonds.log_gift (Gifts' GiftDiamonds).
 */
final class GiftDiamondsFeed
{
    /** gift surface (a Gifts GiftSurface value) => the diamond ledger bucket its receipts are booked in */
    private const LEDGER_TYPE = [
        'room_audio' => UserDiamondLogType::GIFT_ROOM_AUDIO,
        'room_live' => UserDiamondLogType::GIFT_ROOM_LIVE,
        'moment' => UserDiamondLogType::MOMENT,
        'reel' => UserDiamondLogType::REEL,
    ];

    public static function register(): void
    {
        FeatureCalls::register('diamonds.credit_gift', 'agencies', self::credit(...));
        FeatureCalls::register('diamonds.book_gift_month', 'agencies', self::bookMonth(...));
        FeatureCalls::register('diamonds.book_gift_month_later', 'agencies', self::bookMonthLater(...));
        FeatureCalls::register('diamonds.log_gift', 'agencies', self::log(...));
    }

    /**
     * Atomic counter increment, no lockForUpdate and no read-then-save: one conditional UPDATE, so concurrent gifts never serialize on
     * the hot users row and no update is lost. Exchangeable only for a receiver with no agency (a NULL agency_id counts as none).
     *
     * @param  array<int, int>  $userIds
     */
    public static function credit(array $userIds, int $coins): void
    {
        if ($userIds === []) {
            return;
        }

        User::whereIn('id', $userIds)->update([
            'target_earning_needs_update' => DB::raw('GREATEST(target_earning_needs_update, 1)'),
            'exchange_diamonds' => DB::raw("exchange_diamonds + IF(agency_id = 0, {$coins}, 0)"),
        ]);
    }

    /**
     * The month bucket of a whole send in ONE statement (a gift to 20 mics is one INSERT .. ON DUPLICATE, not 20).
     *
     * @param  array<int, int>  $agencyByUser  receiver id => agency id
     */
    public static function bookMonth(array $agencyByUser, int $coins, ?int $sentAt): void
    {
        $rows = [];
        foreach ($agencyByUser as $userId => $agencyId) {
            $rows[] = [$userId, $agencyId, $coins];
        }

        incrementMonthlyDiamondBatch($rows, $sentAt);
    }

    /**
     * The same bucket, queued after the commit. The dedupe key is fixed ONCE here, at dispatch (voice-room/meow-live-backend#392), not
     * inside the job, so the same serialized job carries it across every queue redelivery and its claim really dedupes.
     *
     * Dispatched through AfterCommit::guarded(), not the job's own ->afterCommit(): both register on the same callback list, which
     * the framework runs with a bare foreach, so a queue failure (measured: Predis ConnectionException) used to stop every callback
     * registered after it, including the caller's own notification, though the money had already committed.
     */
    public static function bookMonthLater(int $userId, int $coins, int $sentAt, int $agencyId): void
    {
        $key = (string) Str::uuid();

        AfterCommit::guarded(function () use ($userId, $coins, $sentAt, $agencyId, $key) {
            IncreaseDiamondJob::dispatch($userId, $coins, $sentAt, $agencyId, $key)->onQueue('increment-diamond');
        }, 'IncreaseDiamondJob dispatch failed after a committed gift', ['user_id' => $userId]);
    }

    /**
     * One ledger line per receiver (diamond_before = the month's diamonds before this gift).
     *
     * @param  array<int, int>  $userIds
     */
    public static function log(array $userIds, string $surface, int|float $coins, int $senderId): void
    {
        $type = self::LEDGER_TYPE[$surface] ?? null;
        if ($type === null || $userIds === []) {
            return;
        }

        UserDiamondLogHelper::bulkLogByType(
            collect($userIds)->map(fn ($id) => (object) ['id' => (int) $id]),
            $type,
            $coins,
            $senderId
        );
    }
}
