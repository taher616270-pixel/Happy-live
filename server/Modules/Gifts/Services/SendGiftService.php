<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Support\GiftDiamonds;
use Modules\Gifts\Events\GiftCredited;
use Modules\Gifts\Events\GiftSent;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Eloquent\Collection;
use Str;

class SendGiftService
{

    /**
     * Write one gift send to the ledger: one gift_logs row per receiver, the
     * receivers' diamond credit, and the leaderboard feed.
     *
     * This is the only gift writer in the product. Everything that used to make
     * a second copy of it - one receiver or many, a place or a moment, a PK, a
     * CP, a bag gift, a lucky payout, a retried batch - is a GiftContext.
     *
     * @param Collection<int, User> $receivedUsers
     * @return string the batch key every row of this send shares
     */
    public function send(
        GiftContext $context,
        Gift $gift,
        $number,
        User $senderUser,
        Collection $receivedUsers,
        $totalPrice = null
    ): string {
        if ($totalPrice == null)
            $totalPrice = $gift->price * $number;

        if ($context->enforcesListPrice) {
            $totalPrice = $this->listPrice($gift, $number, $totalPrice, $context);
        }

        if ($context->logsDiamonds()) {
            GiftDiamonds::log(
                $receivedUsers->pluck('id')->all(),
                $context->place->bucket,
                $totalPrice,
                $senderUser->id
            );
        }

        // What the receivers were just credited: the place's lifetime counter (whoever counts what a place earned listens to GiftCredited)
        // grows by exactly what went to its receivers (totalPrice per receiver, the figure gift_logs.giftPrice below carries). The same
        // gate as the receivers' own diamond credit above: a bag-sourced gift books no diamonds, so it does not inflate a counter either.
        if ($context->logsDiamonds()) {
            event(new GiftCredited($context->place->kind, $context->placeId, $totalPrice * $receivedUsers->count()));
        }

        $batchKey = $context->batchKey ?? (string) Str::uuid();

        $rows = [];
        foreach ($receivedUsers as $receivedUser) {
            $rows[] = $this->buildRow(
                $context,
                $gift,
                $number,
                $totalPrice,
                $senderUser,
                $receivedUser,
                $batchKey
            );
        }

        if ($context->batchKey !== null) {
            // Exactly-once rows keyed on the place's UNIQUE (batch key, receiver_id):
            // a re-dispatched or retried job inserts nothing instead of paying
            // the same receivers twice.
            $written = (int) DB::transaction(fn () => DB::table('gift_logs')->insertOrIgnore($rows), attempts: 3);
        } else {
            // Ordered by receiver_id so concurrent sends take the row locks in
            // the same order and cannot deadlock each other.
            usort($rows, fn($a, $b) => $a['receiver_id'] <=> $b['receiver_id']);
            DB::table('gift_logs')->insert($rows);
            $written = count($rows);
        }

        $this->tellPlaceMedals($rows, $written);

        if ($context->feedsRankings) {
            $this->recordGiftRankings($context, $rows);
        }

        $receiverIds = $receivedUsers->pluck('id')->map(fn ($id) => (int) $id)->all();
        DB::afterCommit(fn () => event(new GiftSent(
            $context->place->kind,
            $context->placeId,
            (int) $senderUser->id,
            $receiverIds,
            (int) $gift->id,
            (int) $number,
            $totalPrice,
            $batchKey,
        )));

        return $batchKey;
    }

    /**
     * A gift sent at a place, to anybody, counts toward the place's medals by what the place's board counts for it: the rows' giftPrice (the
     * lucky payout writes its host cut as the row price, so it counts the same). Told once per send, after the commit, and only for the rows
     * this call really wrote (a retried batch writes none and counts nothing). The place medals answer place_medals.add_received; without
     * them nobody answers. A failure of the medal never undoes or fails a paid gift.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function tellPlaceMedals(array $rows, int $written): void
    {
        $placeId = (int) ($rows[0][\Modules\Gifts\Support\GiftLedger\LedgerNames::PLACE_COLUMN] ?? 0);
        $coins = (float) ($rows[0]['giftPrice'] ?? 0) * $written;
        if ($placeId <= 0 || $coins <= 0) {
            return;
        }

        DB::afterCommit(function () use ($placeId, $coins) {
            try {
                \App\Support\FeatureCalls::call('place_medals.add_received', null, $placeId, $coins);
            } catch (\Throwable $e) {
                Log::error('place_medals.add_received failed after a committed gift', ['place_id' => $placeId, 'coins' => $coins, 'exception' => $e]);
            }
        });
    }

    /**
     * Feed the unified Redis ranking (the RankingFeed port) from the gift_logs rows
     * that were just inserted. One row carries giftPrice = totalPrice; multi-receiver
     * sends insert one row per receiver, so adding per row reproduces EXACTLY the
     * legacy cron's SUM(giftPrice) GROUP BY {sender|receiver|owner|agency}.
     *
     * Owner decision: this NORMAL-gift path feeds wealth/charm/place/agency only.
     * Lucky-gift spending is isolated in its own 'lucky' section (handled in
     * FinishLuckyRound) and never touches wealth or charm here.
     *
     * Best-effort: a Redis failure must NEVER break gift sending. The gift_logs +
     * DB-source-of-truth remain authoritative; ranking:backfill self-heals any miss.
     *
     * @param array<int, array<string, mixed>> $rows inserted gift_logs rows
     */
    private function recordGiftRankings(GiftContext $context, array $rows): void
    {
        try {
            // Pre-aggregate per (section, member) so a multi-receiver send (~256 rows)
            // produces a handful of distinct increments instead of ~256 inline
            // ZINCRBYs, then flush them in ONE pipeline (addBatch). End state is
            // identical to looping add() — SUM(giftPrice) GROUP BY {column}.
            $bySection = ['wealth' => [], 'charm' => [], 'agency' => []];
            $placeSection = $context->place->rankingSection;
            $placeColumn = $context->place->rankingColumn;
            if ($placeSection !== null && $placeColumn !== null) {
                $bySection[$placeSection] = [];
            }

            foreach ($rows as $row) {
                $price = (float) ($row['giftPrice'] ?? 0);
                if ($price <= 0) {
                    continue;
                }

                $sender   = (int) ($row['sender_id'] ?? 0);
                $receiver = (int) ($row['receiver_id'] ?? 0);
                $owner    = $placeColumn === null ? 0 : (int) ($row[$placeColumn] ?? 0);
                $agencyId = (int) ($row['agency_id'] ?? 0);

                // Guard each member > 0 BEFORE aggregating (mirrors the agency guard
                // already below). A non-contract place owner (uid=0), an absent
                // receiver/sender, or a userless box path would otherwise seed a "0"
                // member into the aggregate. addBatch() drops it again at flush time,
                // but guarding here makes the intent explicit and keeps the pipeline
                // free of phantom-0 work — the leaderboard NEVER carries member "0".
                if ($sender > 0) {
                    $bySection['wealth'][$sender] = ($bySection['wealth'][$sender] ?? 0.0) + $price;
                }
                if ($receiver > 0) {
                    $bySection['charm'][$receiver] = ($bySection['charm'][$receiver] ?? 0.0) + $price;
                }
                if ($owner > 0) {
                    $bySection[$placeSection][$owner] = ($bySection[$placeSection][$owner] ?? 0.0) + $price;
                }
                if ($agencyId > 0) {
                    $bySection['agency'][$agencyId] = ($bySection['agency'][$agencyId] ?? 0.0) + $price;
                }
            }

            \App\Support\FeatureCalls::call('ranking_feed.add_batch', null, $bySection);
        } catch (\Throwable $e) {
            Log::warning('recordGiftRankings failed (ranking redis best-effort)', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The gift_logs row - the one record every money report downstream reads.
     *
     * The block at the bottom is the difference between a place and a moment: a
     * place gift books the owner cut, the receiver's agency, both family ids and
     * the unit price the reconciliation sums; a moment gift books none of them.
     * See GiftPlace::$recordsAttribution.
     */
    private function buildRow(
        GiftContext $context,
        Gift $gift,
        $number,
        $totalPrice,
        User $senderUser,
        User $receivedUser,
        string $batchKey
    ): array {
        $now = date('Y-m-d H:i:s', time());

        $row = [
            'giftId'           => $gift->id,
            'giftName'         => $gift->name ?: '_',
            'giftNum'          => $number,
            'giftPrice'        => $totalPrice,
            'app_profit_coins' => $totalPrice,
            'sender_id'        => $senderUser->id,
            'receiver_id'      => $receivedUser->id,
            'is_play'          => $context->isPlay ? 2 : 1,
            'type'             => 2,
            'pk'               => $context->isPk,
            'cp_id'            => $context->cpIds[$receivedUser->id] ?? null,
            'source_type'      => $context->coinSource?->value,
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        if ($context->place->idColumn !== null) {
            $row[$context->place->idColumn] = $context->placeId;
        }
        if ($context->place->batchKeyColumn !== null) {
            $row[$context->place->batchKeyColumn] = $batchKey;
        }
        $row += $context->columns;

        if ($context->place->recordsAttribution) {
            $row['receiver_obtain']    = $totalPrice;
            // the owner-obtain column intentionally not set: this 3% figure was never
            // paid to anyone (no wallet/diamond/transaction reads it) — it only
            // rendered as a misleading "place owner income" number in the admin
            // grid/export. Owner 2026-09-04: stop the calculation, keep the
            // column and its historical data untouched (no dropColumn).
            $row['agency_id']          = $receivedUser->agency_id;
            $row['receiver_family_id'] = $receivedUser->family_id;
            $row['sender_family_id']   = $senderUser->family_id;
            $row['total']              = $gift->price;
        }

        return $row;
    }

    /**
     * A total that does not match the gift's list price is not trusted: the row
     * is written at gift->price * number instead. Logged rather than thrown, so
     * a send never fails on it.
     *
     * Skipped for the lucky payout, which is a configured share of the list
     * price by design - clamping it there pays every receiver the full price.
     */
    private function listPrice(Gift $gift, $number, $totalPrice, GiftContext $context)
    {
        $expectedTotal = $gift->price * $number;

        if (abs($totalPrice - $expectedTotal) <= 0.01) {
            return $totalPrice;
        }

        Log::warning('Gift price mismatch', [
            'gift_id'     => $gift->id,
            'expected'    => $expectedTotal,
            'received'    => $totalPrice,
            'gift_price'  => $gift->price,
            'number'      => $number,
            'source_type' => $context->coinSource?->value,
        ]);

        return $expectedTotal;
    }
}
