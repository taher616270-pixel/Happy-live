<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's approval 2026-10-08 ("any dead table is dropped, even with a row or two").
 *
 * Only tables with ZERO references in app/, Modules/, routes/, config/ and the seeders are listed (a test pins that:
 * DeadTablesAreNotReferencedTest). A table that exists on this database is dropped; one that does not is skipped, so the
 * migration is idempotent and the same on every client (the "would_change" set is simply the tables found).
 *
 * Before a table that HAS rows is dropped, its rows and its SHOW CREATE TABLE go to
 * storage/app/dropped-tables/<table>-<date>.json. If that file cannot be written the table is NOT dropped.
 * A table that another table's foreign key points at is not dropped either (logged).
 *
 * Deliberately NOT here (they look dead by table name but are live; see the issue comment): user_payment_withdraw_fields (one of the
 * sixteen 2026_09_14 restored as live, sibling of the live user_payment_withdraws; RestoreLiveFeatureTablesTest pins it), streaming_analytics
 * (StreamingAnalytics model, UtdStreamController), agency_manger_deleteds, bans_rooms, nowpayments_orders, percentage_games,
 * percentage_game_users, room_private_messages, superadmin_banner_requests, charge_king_rewards, silver_histories, telescope_*.
 *
 * down(): recreates every table that has a dump file from its saved CREATE statement and puts its rows back. A table that was
 * empty has no dump file and is NOT recreated (its structure is still in the migrations that created it): this is documented,
 * not silent.
 */
return new class extends Migration
{
    /** @var string[] */
    public const TABLES = [
        // (a) no reference, zero rows on all installed servers
        'OwnerAgancyBide', 'change_agency_mangers', 'fairluck_loss_pool_totals', 'gm_orders', 'monads', 'off_reads',
        'recharge_requests', 'sheets', 'store_logs', 'user_union_tj', 'user_unions',
        'entity_wallet_di_backup_2026_08_18', 'gift_logs_union_id_backup_2026_08_31', 'resync_parent_backup_2026_08_19',
        // (b) no reference, rows exported first
        'agency_wallet_balance_backup_2026_08_31', 'backfill_bd_country_backup_2026_08_19', 'room_cup_targets',
        // (c) leftovers of removed features
        'room_cup_rewards', 'user_view_reals',
    ];

    private const DIR = 'app/dropped-tables';

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if ($this->referencedByForeignKey($table)) {
                Log::warning("drop_dead_tables_729: {$table} is the target of a foreign key, left in place");
                continue;
            }

            $rows = DB::table($table)->count();
            if ($rows > 0 && ! $this->export($table)) {
                Log::warning("drop_dead_tables_729: could not export {$table} ({$rows} rows), left in place");
                continue;
            }

            Schema::drop($table);
        }
    }

    /** See the class comment: restores the tables that were exported; empty ones are not recreated. */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table)) {
                continue;
            }
            $file = $this->latestDump($table);
            if (! $file) {
                continue;
            }
            $dump = json_decode(File::get($file), true);
            if (! is_array($dump) || empty($dump['create'])) {
                continue;
            }
            DB::unprepared($dump['create']);
            foreach (array_chunk($dump['rows'] ?? [], 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
    }

    private function export(string $table): bool
    {
        $create = (array) (DB::select('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')[0] ?? []);
        $create = $create['Create Table'] ?? null;
        if (! $create) {
            return false;
        }

        $dir = storage_path(self::DIR);
        if (! File::isDirectory($dir) && ! File::makeDirectory($dir, 0775, true)) {
            return false;
        }

        $payload = json_encode([
            'table' => $table,
            'dropped_at' => now()->toIso8601String(),
            'create' => $create,
            'rows' => DB::table($table)->get()->map(fn ($r) => (array) $r)->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);

        $path = $dir . DIRECTORY_SEPARATOR . $table . '-' . now()->format('Y-m-d') . '.json';

        return $payload !== false && File::put($path, $payload) !== false
            && count(json_decode(File::get($path), true)['rows'] ?? []) === DB::table($table)->count();
    }

    private function latestDump(string $table): ?string
    {
        $files = glob(storage_path(self::DIR) . DIRECTORY_SEPARATOR . $table . '-*.json') ?: [];
        sort($files);

        return $files ? end($files) : null;
    }

    private function referencedByForeignKey(string $table): bool
    {
        return DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('REFERENCED_TABLE_NAME', $table)
            ->exists();
    }
};
