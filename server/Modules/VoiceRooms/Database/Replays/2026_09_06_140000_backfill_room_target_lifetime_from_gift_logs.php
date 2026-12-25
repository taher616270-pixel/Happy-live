<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * rooms.target_lifetime_diamonds shipped yesterday as default(0)
 * (2026_09_05_220000) and was never filled from history, so the "total
 * collected" figure the Room Target screen puts beside the room's cover
 * counted from the moment the column was added instead of from the room's
 * first gift.
 *
 * The history is rebuilt from gift_logs, which is the very ledger the live
 * counter is fed from: RoomTargetService::recordGift() is called by
 * SendGiftService::send() with totalPrice * receivers, and that same send
 * writes one gift_logs row per receiver carrying giftPrice = totalPrice. So
 * SUM(giftPrice) per room reproduces the counter increment for increment.
 * Both gates the hook applies are applied here too: the send must belong to a
 * room ($context->hasRoom() -> room_id IS NOT NULL) and a bag-funded send
 * books no diamonds ($context->logsDiamonds() -> source_type <> 'gift').
 *
 * rooms.total_diamond is deliberately NOT the source, despite being the older
 * and much bigger number on the same row. It answers a different question --
 * it is room XP, and it is fed from two places this counter is not:
 *   - GiftLogService dispatches UpdateRoomLevelJob only when room->type is
 *     'audio', so a live room sits at 0 while its host has been paid;
 *   - the lucky path (ProcessLuckyGiftPostJob::upgradeRoomLevel) feeds it the
 *     whole combo deduction, while the hosts only receive host_percentage of
 *     it, so it can read many times what the room received.
 * Paying a reward ladder off that number would overstate what rooms earned.
 *
 * THE MONEY GUARD. room_target_cycles.start_diamonds pins the counter at the
 * instant a cycle opened, and progress is (counter - start_diamonds). Raising
 * the counter on its own would therefore hand every open cycle the room's
 * entire history as this period's progress and mark tiers achieved that
 * nobody earned. Every cycle row of a room is moved by the SAME delta as that
 * room's counter: a pure change of origin, under which both (counter -
 * start_diamonds) and the gap between consecutive cycles are unchanged to the
 * diamond. Cycles move BEFORE the counter, so the only intermediate state a
 * concurrent recordGift() could read is one that UNDER-states progress, and
 * an understated progress can never award a tier. room_target_rewards is
 * neither read nor written here: money already distributed or claimed is left
 * exactly as it is.
 */
return new class extends Migration
{
    /** Rooms locked per transaction: bounds how long a gift can be blocked. */
    private const CHUNK = 200;

    public function up(): void
    {
        foreach (['rooms', 'gift_logs', 'room_target_cycles'] as $table) {
            if (!Schema::hasTable($table)) {
                return;
            }
        }

        if (!Schema::hasColumn('rooms', 'target_lifetime_diamonds')
            || !Schema::hasColumn('gift_logs', 'room_id')
            || !Schema::hasColumn('gift_logs', 'giftPrice')
            || !Schema::hasColumn('room_target_cycles', 'start_diamonds')) {
            return;
        }

        $hasSourceType = Schema::hasColumn('gift_logs', 'source_type');

        DB::table('rooms')->select('id')->chunkById(self::CHUNK, function ($rooms) use ($hasSourceType) {
            $ids = $rooms->pluck('id')->all();

            DB::transaction(function () use ($ids, $hasSourceType) {
                // recordGift() locks the room row first and the cycle rows
                // second; taking them in that same order here keeps the two
                // off a deadlock, and holds a concurrent gift for one chunk.
                $current = DB::table('rooms')
                    ->whereIn('id', $ids)
                    ->lockForUpdate()
                    ->pluck('target_lifetime_diamonds', 'id');

                $collected = DB::table('gift_logs')
                    ->whereIn('room_id', $ids)
                    ->when($hasSourceType, fn ($q) => $q->where(
                        fn ($w) => $w->whereNull('source_type')->orWhere('source_type', '<>', 'gift')
                    ))
                    ->groupBy('room_id')
                    ->selectRaw('room_id, SUM(giftPrice) AS collected')
                    ->pluck('collected', 'room_id');

                foreach ($collected as $roomId => $total) {
                    // Upwards only. The counter is defined as never
                    // decreasing, and a room whose counter already runs ahead
                    // of its rows (a re-dispatched lucky batch credits the
                    // counter again while its rows insertOrIgnore) must not be
                    // walked back by a repair.
                    $delta = (int) round((float) $total) - (int) $current->get($roomId, 0);
                    if ($delta <= 0) {
                        continue;
                    }

                    DB::table('room_target_cycles')
                        ->where('room_id', $roomId)
                        ->increment('start_diamonds', $delta);

                    DB::table('rooms')
                        ->where('id', $roomId)
                        ->increment('target_lifetime_diamonds', $delta);
                }
            });
        });
    }

    public function down(): void
    {
        // Not reversible: this rebuilds a lifetime total from the ledger it was
        // always meant to mirror. Re-zeroing it would leave every cycle
        // baseline pointing at an origin that no longer exists. The reversal
        // that does exist is dropping the column (2026_09_05_220000).
    }
};
