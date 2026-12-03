<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Covering-lead index for "this host's diamonds under this agency this
 * month" (App\Services\Diamonds\DiamondReadService::agencyMonthTotal and
 * every other receiver+agency+month aggregate over gift_logs).
 *
 * The existing gift_logs indexes never lead with both equality columns
 * (receiver_id, agency_id) before the created_at range:
 *   - gift_logs_receiver_id_created_at_giftprice_index (receiver_id, created_at, giftPrice)
 *     -> no agency_id, so it still scans every agency this receiver earned in.
 *   - idx_gift_logs_created_agency_receiver_price (created_at, agency_id, receiver_id, giftPrice)
 *     -> leads with created_at, a RANGE column, so MySQL can only use it to
 *        bound the scan to "this month" across ALL agencies and receivers
 *        before filtering agency_id/receiver_id row by row.
 *
 * Leading with the two equality columns (receiver_id, agency_id) narrows the
 * B-tree seek to this exact host+agency pair first, then range-scans
 * created_at within that tiny slice.
 *
 * Additive only — no existing index is touched. Idempotent (skips creation
 * if an index with this leading-column prefix already exists) and
 * reversible.
 *
 * MAINTENANCE WINDOW WARNING: gift_logs is the heaviest write table in the
 * platform (a row is inserted per gift receiver on every gift sent). Adding
 * this index takes a metadata/rebuild lock proportional to table size on
 * MySQL/MariaDB — run this against a client's production database only
 * inside a maintenance window.
 */
return new class extends Migration
{
    private const INDEX_NAME = 'idx_gift_logs_receiver_agency_created';

    private const COLUMNS = ['receiver_id', 'agency_id', 'created_at'];

    public function up(): void
    {
        if (!Schema::hasTable('gift_logs')) {
            return;
        }

        if ($this->compositeIndexExists('gift_logs', self::COLUMNS)) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->index(self::COLUMNS, self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('gift_logs')) {
            return;
        }

        if ($this->indexNameExists('gift_logs', self::INDEX_NAME)) {
            Schema::table('gift_logs', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }

    /**
     * True if any existing index starts with exactly the given leading columns.
     */
    private function compositeIndexExists(string $table, array $leadingColumns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            $columns = array_values($index['columns'] ?? []);
            if (array_slice($columns, 0, count($leadingColumns)) === $leadingColumns) {
                return true;
            }
        }

        return false;
    }

    private function indexNameExists(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }
};
