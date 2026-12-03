<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seven shared index migrations of the base (2025_05_06_134100, 2026_04_21_000006, 2026_04_28_100000, 2026_05_10_114100,
 * 2026_05_12_100001, 2026_05_18_053056, 2026_05_25_000001) touch gifts tables next to tables of other features. They skip a
 * table that is not there now, so the base installs on its own; but when gifts is installed on a base that already ran them,
 * those indexes were never created. This migration is the guarantee: it adds every index below that is missing, and only that.
 * The list is the index set of a full install (every module on) when the module moved. A table or a column that is not there is
 * skipped; an index that exists (by name) is left alone. Safe to run any number of times.
 */
return new class extends Migration {
    private const INDEXES = [
        'gift_logs' => [
            'gift_logs_app_profit_coins_index' => ['unique' => false, 'columns' => ['app_profit_coins']],
            'gift_logs_giftid_index' => ['unique' => false, 'columns' => ['giftId']],
            'gift_logs_receiver_id_created_at_giftprice_index' => ['unique' => false, 'columns' => ['receiver_id', 'created_at', 'giftPrice']],
            'gift_logs_roomowner_id_created_at_giftprice_index' => ['unique' => false, 'columns' => ['roomowner_id', 'created_at', 'giftPrice']],
            'gift_logs_room_boom_idx' => ['unique' => false, 'columns' => ['room_id', 'room_boom_level', 'start_boom_ranking', 'created_at']],
            'gift_logs_sender_id_created_at_giftprice_index' => ['unique' => false, 'columns' => ['sender_id', 'created_at', 'giftPrice']],
            'idx_gift_logs_agency_ranking' => ['unique' => false, 'columns' => ['agency_id', 'created_at', 'giftPrice']],
            'idx_gift_logs_cp_id_created_at' => ['unique' => false, 'columns' => ['cp_id', 'created_at']],
            'idx_gift_logs_created_agency_receiver_price' => ['unique' => false, 'columns' => ['created_at', 'agency_id', 'receiver_id', 'giftPrice']],
            'idx_gift_logs_receiver_agency_created' => ['unique' => false, 'columns' => ['receiver_id', 'agency_id', 'created_at']],
            'idx_gift_logs_receiver_family_id' => ['unique' => false, 'columns' => ['receiver_family_id']],
            'idx_gift_logs_receiver_sender_price' => ['unique' => false, 'columns' => ['receiver_id', 'sender_id', 'giftPrice']],
            'idx_gift_logs_room_ranking' => ['unique' => false, 'columns' => ['room_id', 'created_at', 'giftPrice']],
            'idx_gift_logs_sender_family_id' => ['unique' => false, 'columns' => ['sender_family_id']],
            'uq_gift_logs_room_boom_uuid_receiver' => ['unique' => true, 'columns' => ['room_boom_uuid', 'receiver_id']],
        ],
        'user_gifts' => [
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $have = collect(Schema::getIndexes($table))->pluck('name')->map(fn ($n) => strtolower((string) $n))->all();
            foreach ($indexes as $name => $spec) {
                if (in_array(strtolower($name), $have, true) || ! Schema::hasColumns($table, $spec['columns'])) {
                    continue;
                }
                Schema::table($table, function (Blueprint $blueprint) use ($spec, $name) {
                    $spec['unique'] ? $blueprint->unique($spec['columns'], $name) : $blueprint->index($spec['columns'], $name);
                });
            }
        }
    }

    public function down(): void
    {
        // nothing to undo: an index that was missing is only ever added
    }
};
