<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gift diamonds when no agencies feature is installed.
 *
 * Gifts asks `diamonds.credit_gift` (the agencies owner). This install has
 * no Agencies module, so nobody answered and a paid gift credited the
 * receiver nothing: gift_logs recorded it, the wallet stayed 0. The wallet
 * owns the user diamond (users.exchange_diamonds) and answers
 * `user_diamonds.credit`; the base bridges the two only while no Agencies
 * module exists on disk, so installing agencies later takes the name back
 * without a duplicate-registration clash.
 *
 * Rule (the package's own): a receiver with no agency (agency_id null or 0)
 * gets user diamonds equal to the gift coins. Coins themselves never move
 * to the receiver; the sender's coin_balance is what was charged.
 */
final class GiftDiamondBridge
{
    public static function register(): void
    {
        if (is_dir(base_path('Modules/Agencies')) || is_dir(base_path('Modules/AgencyApp')) || FeatureCalls::has('diamonds.credit_gift')) {
            return;
        }
        FeatureCalls::register('diamonds.credit_gift', 'base', function (mixed $userIds, mixed $coins): void {
            $coins = (int) $coins;
            if ($coins < 1) {
                return;
            }
            $ids = self::noAgencyIds(array_map('intval', (array) $userIds));
            if ($ids === []) {
                return;
            }
            FeatureCalls::call('user_diamonds.credit', [], $ids, $coins, 'gift_audio', 'gift-bridge:' . Str::uuid());
        });
        // Month buckets and the agency diamond ledger are the agencies
        // owner's; with no agencies there is nothing to book, and the wallet
        // credit above already wrote the user-diamond ledger line.
        FeatureCalls::register('diamonds.book_gift_month', 'base', fn (mixed ...$args) => null);
        FeatureCalls::register('diamonds.book_gift_month_later', 'base', fn (mixed ...$args) => null);
        FeatureCalls::register('diamonds.log_gift', 'base', fn (mixed ...$args) => null);
    }

    /** @param list<int> $ids @return list<int> */
    private static function noAgencyIds(array $ids): array
    {
        if ($ids === [] || ! SchemaProbe::hasColumn('users', 'agency_id')) {
            return $ids;
        }

        return DB::table('users')
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('agency_id')->orWhere('agency_id', 0))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Credit recorded gifts that never reached the wallet (sent while no
     * diamond owner answered). Idempotent per gift_logs row: the wallet
     * ledger key `gift-log:{id}` makes a repeat a no-op, so this only ever
     * pays a recorded gift once, at its recorded price. Returns rows paid.
     */
    public static function reconcile(int $limit = 500): int
    {
        if (! SchemaProbe::hasTable('gift_logs') || ! SchemaProbe::hasTable('f_wallet__diamond_logs')) {
            return 0;
        }
        $rows = DB::table('gift_logs as g')
            ->join('users as u', 'u.id', '=', 'g.receiver_id')
            ->when(SchemaProbe::hasColumn('users', 'agency_id'),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('u.agency_id')->orWhere('u.agency_id', 0)))
            ->where('g.giftPrice', '>=', 1)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('f_wallet__diamond_logs as d')
                ->whereColumn('d.user_id', 'g.receiver_id')
                ->whereRaw("d.idempotency_key = CONCAT('gift-log:', g.id)"))
            ->orderBy('g.id')
            ->limit($limit)
            ->get(['g.id', 'g.receiver_id', 'g.sender_id', 'g.giftPrice']);
        $paid = 0;
        foreach ($rows as $row) {
            $credited = FeatureCalls::call(
                'user_diamonds.credit',
                [],
                [(int) $row->receiver_id],
                (int) floor((float) $row->giftPrice),
                'gift_audio',
                'gift-log:' . (int) $row->id,
                (int) $row->sender_id
            );
            if ((array) $credited !== []) {
                $paid++;
            }
        }

        return $paid;
    }
}
