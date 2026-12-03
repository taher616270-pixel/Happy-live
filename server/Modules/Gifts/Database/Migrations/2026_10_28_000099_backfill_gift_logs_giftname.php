<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_10_28_000100 makes gift_logs.giftName NOT NULL, and the column was nullable (2025_04_03) so carried-over rows hold NULL there: on a strict
 * server that ALTER fails with 1265 on the first such row. This runs just before it and gives those rows the empty name the ledger writes for a
 * carry, so the column can tighten. A row that already has a name is not touched; a server that already ran 000100 has no NULL left.
 */
return new class extends Migration
{
    private const CHUNK = 5000;

    public function up(): void
    {
        if (! Schema::hasTable('gift_logs') || ! Schema::hasColumn('gift_logs', 'giftName')) {
            return;
        }

        // gift_logs is the biggest table there is: one UPDATE over it would hold its locks for the whole table. It goes by id ranges, each its own
        // short statement, so a client with millions of rows never blocks a send; the range runs to the largest id there was when it started, and
        // a second run finds nothing left to change.
        $last = (int) DB::table('gift_logs')->max('id');
        for ($from = (int) DB::table('gift_logs')->min('id'); $from <= $last; $from += self::CHUNK) {
            DB::table('gift_logs')->whereBetween('id', [$from, $from + self::CHUNK - 1])->whereNull('giftName')->update(['giftName' => '']);
        }
    }

    public function down(): void
    {
        // nothing: the empty name is what the ledger writes for a row that carries none
    }
};
