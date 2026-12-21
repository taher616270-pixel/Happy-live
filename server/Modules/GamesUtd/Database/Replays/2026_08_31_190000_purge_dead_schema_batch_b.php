<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Drops four dead schema items.
 *
 * 1. game_wallets: no code reads or writes it. The rest of the "game" family is in use and not touched (game_seats,
 * game_sessions, game_provider_settings, game_processed_orders, game_charge_histories, percentage_games,
 * percentage_game_users).
 *
 * 2. wallet_transactions_backup: nothing uses it outside its own create migration. wallet_transactions (no _backup
 * suffix) is another table and is not touched.
 *
 * 3. gift_logs.union_id and idx_gift_logs_union_id: no writer sets union_id, and its two display-only readers are
 * gone. Any non-NULL value is backed up (gift_log_id, union_id) before the column is dropped, and restored on
 * rollback. gift_logs is the heaviest write table in the platform: on a large database, run this inside a maintenance
 * window.
 *
 * 4. agencies: the single-column indexes idx_agencies_app_owner_id and idx_app_owner_id are covered by the left
 * prefix of the UNIQUE uq_agencies_app_owner_id_type (app_owner_id, type) of 2026_08_24_120000. Only that one is
 * kept.
 *
 * Safety: 1 and 2 are dropped only when the table is empty at run time; a table with rows is skipped and logged. 4 is
 * skipped and logged when the unique index is missing, so agencies.app_owner_id is never left without an index.
 *
 * Idempotent both ways: every step is guarded by hasTable / hasColumn / index existence checks.
 */
return new class extends Migration
{
    private const UNION_ID_BACKUP = 'gift_logs_union_id_backup_2026_08_31';

    public function up(): void
    {
        $this->dropGameWallets();
        $this->dropWalletTransactionsBackup();
        $this->dropGiftLogsUnionId();
        $this->dropDuplicateAgencyIndexes();
    }

    public function down(): void
    {
        $this->restoreDuplicateAgencyIndexes();
        $this->restoreGiftLogsUnionId();
        $this->restoreWalletTransactionsBackup();
        $this->restoreGameWallets();
    }

    private function dropGameWallets(): void
    {
        if (!Schema::hasTable('game_wallets')) {
            return;
        }

        $count = DB::table('game_wallets')->count();
        if ($count > 0) {
            Log::warning('purge_dead_schema_batch_b: game_wallets is not empty, skipping drop', ['rows' => $count]);
            return;
        }

        Schema::drop('game_wallets');
    }

    private function restoreGameWallets(): void
    {
        if (Schema::hasTable('game_wallets')) {
            return; // still exists: drop was skipped (not empty) or already restored
        }

        Schema::create('game_wallets', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('balance');
            $table->integer('used')->default(0);
            $table->timestamps();
            // Original column used DATE_FORMAT(created_at, '%Y-%m'), but
            // MariaDB rejects DATE_FORMAT() in a GENERATED ALWAYS AS clause.
            // LEFT(created_at, 7) is deterministic and yields the identical
            // 'YYYY-MM' value; safe since game_wallets has zero live readers.
            $table->string('month', 7)->storedAs('LEFT(created_at, 7)')->index();
        });
    }

    private function dropWalletTransactionsBackup(): void
    {
        if (!Schema::hasTable('wallet_transactions_backup')) {
            return;
        }

        $count = DB::table('wallet_transactions_backup')->count();
        if ($count > 0) {
            Log::warning('purge_dead_schema_batch_b: wallet_transactions_backup is not empty, skipping drop', ['rows' => $count]);
            return;
        }

        Schema::drop('wallet_transactions_backup');
    }

    private function restoreWalletTransactionsBackup(): void
    {
        if (Schema::hasTable('wallet_transactions_backup')) {
            return;
        }

        Schema::create('wallet_transactions_backup', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type');
            $table->double('value', 8, 2);
            $table->text('description')->nullable();
            $table->text('description_data')->nullable();
            $table->timestamp('original_created_at');
            $table->timestamps();
        });
    }

    private function dropGiftLogsUnionId(): void
    {
        if (!Schema::hasTable('gift_logs') || !Schema::hasColumn('gift_logs', 'union_id')) {
            return;
        }

        if (!Schema::hasTable(self::UNION_ID_BACKUP)) {
            Schema::create(self::UNION_ID_BACKUP, function (Blueprint $table) {
                $table->unsignedInteger('gift_log_id')->primary();
                $table->integer('union_id');
            });

            DB::table('gift_logs')->whereNotNull('union_id')->chunkById(1000, function ($rows) {
                $backup = $rows->map(fn ($row) => [
                    'gift_log_id' => $row->id,
                    'union_id' => $row->union_id,
                ])->all();

                if ($backup !== []) {
                    DB::table(self::UNION_ID_BACKUP)->insert($backup);
                }
            });
        }

        if ($this->hasIndex('gift_logs', 'idx_gift_logs_union_id')) {
            Schema::table('gift_logs', fn (Blueprint $table) => $table->dropIndex('idx_gift_logs_union_id'));
        }

        Schema::table('gift_logs', fn (Blueprint $table) => $table->dropColumn('union_id'));
    }

    private function restoreGiftLogsUnionId(): void
    {
        if (!Schema::hasTable('gift_logs') || Schema::hasColumn('gift_logs', 'union_id')) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $table) {
            $table->integer('union_id')->comment('معرف النقابة')->nullable();
        });

        if (!$this->hasIndex('gift_logs', 'idx_gift_logs_union_id')) {
            Schema::table('gift_logs', fn (Blueprint $table) => $table->index('union_id', 'idx_gift_logs_union_id'));
        }

        if (Schema::hasTable(self::UNION_ID_BACKUP)) {
            DB::table(self::UNION_ID_BACKUP)->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('gift_logs')->where('id', $row->gift_log_id)->update(['union_id' => $row->union_id]);
                }
            }, 'gift_log_id');

            Schema::drop(self::UNION_ID_BACKUP);
        }
    }

    private function dropDuplicateAgencyIndexes(): void
    {
        if (!Schema::hasTable('agencies')) {
            return;
        }

        if (!$this->hasIndex('agencies', 'uq_agencies_app_owner_id_type')) {
            Log::warning('purge_dead_schema_batch_b: uq_agencies_app_owner_id_type missing, skipping agencies index cleanup');
            return;
        }

        foreach (['idx_agencies_app_owner_id', 'idx_app_owner_id'] as $index) {
            if ($this->hasIndex('agencies', $index)) {
                Schema::table('agencies', fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    private function restoreDuplicateAgencyIndexes(): void
    {
        if (!Schema::hasTable('agencies')) {
            return;
        }

        foreach (['idx_agencies_app_owner_id', 'idx_app_owner_id'] as $index) {
            if (!$this->hasIndex('agencies', $index)) {
                Schema::table('agencies', fn (Blueprint $table) => $table->index('app_owner_id', $index));
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])) > 0;
    }
};
