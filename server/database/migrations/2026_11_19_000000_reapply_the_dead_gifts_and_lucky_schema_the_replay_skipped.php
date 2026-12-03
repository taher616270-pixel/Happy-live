<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The part of 2026_10_21_110000_drop_dead_gifts_and_lucky_schema that a server which ran the old history never got (Nuo 2026-11-19, upgrade to e4babbefd7; the demo too).
 *
 * The feature wrappers (gifts_/lucky_/voice_rooms_replays_drop_dead_gifts_and_lucky_schema) call BaseMigrationReplay::onlyAfter, which read "no row of the base migration and no
 * baseline row" as "not mine" and returned without running - and the migrator recorded the wrapper as done. So the rows say it ran and the schema says it did not: gifts.hot,
 * gifts.international_gift, user_luck_profiles.medium_wallet_wins / jackpot_wallet_wins, the four tables fair_luck_loss_ledgers, fair_luck_daily_stats, user_lucky_gift_counts,
 * user_lucky_gift_reports, and the view rooms_view_with_today_rank (SELECT * over `rooms`, broken since `rooms` lost columns, which stops mysqldump at the letter r).
 * A wrapper's row cannot be run again, so this is the same work under a new name, written from the replay with the same guards and the same backup tables
 * (<table>_backup_20261021, <table>_dropped_columns_backup_20261021): a server that is already right (built from the baseline, or the replay ran) changes nothing.
 * The wrappers themselves now run on such a server (BaseMigrationReplay), so a feature installed later is no longer skipped.
 *
 * Not here: gift_logs (the hottest write table: its five dead columns go in 2026_11_19_000100, which can be run on its own, online, in a quiet hour) and
 * gift_logs.roomowner_obtain, which the owner keeps (2026-09-04, "keep the column and its historical data untouched").
 * Nothing is lost: the values and the rows are copied to the backup tables before anything goes; down() leaves them (a migration never drops a backup).
 */
return new class extends Migration
{
    private const GIFT_COLUMNS = ['hot', 'international_gift'];

    private const PROFILE_COLUMNS = ['medium_wallet_wins', 'jackpot_wallet_wins'];

    public function up(): void
    {
        // each feature table is asked about by name first (BaseMigrationsNeedNoFeatureTableTest): a server without that feature skips its part
        if (Schema::hasTable('gifts')) {
            $this->dropColumns('gifts', self::GIFT_COLUMNS, 'gifts_dropped_columns_backup_20261021', [
                'hot' => '`hot` IS NOT NULL',
                'international_gift' => '`international_gift` <> 0',
            ]);
        }

        if (Schema::hasTable('user_luck_profiles')) {
            $this->dropColumns('user_luck_profiles', self::PROFILE_COLUMNS, 'user_luck_profiles_dropped_columns_backup_20261021', [
                'medium_wallet_wins' => 'COALESCE(`medium_wallet_wins`, 0) <> 0',
                'jackpot_wallet_wins' => 'COALESCE(`jackpot_wallet_wins`, 0) <> 0',
            ]);
        }

        $there = [
            'fair_luck_loss_ledgers' => Schema::hasTable('fair_luck_loss_ledgers'),
            'fair_luck_daily_stats' => Schema::hasTable('fair_luck_daily_stats'),
            'user_lucky_gift_counts' => Schema::hasTable('user_lucky_gift_counts'),
            'user_lucky_gift_reports' => Schema::hasTable('user_lucky_gift_reports'),
        ];
        foreach (array_keys(array_filter($there)) as $table) {
            $backup = $table . '_backup_20261021';
            $rows = DB::table($table)->count();
            if ($rows > 0) {
                // a backup left by an earlier run that stopped half way holds only part of the rows: top it up by id, then count before anything is dropped
                if (! Schema::hasTable($backup)) {
                    DB::statement("CREATE TABLE `{$backup}` AS SELECT * FROM `{$table}`");
                } elseif (DB::table($backup)->count() < $rows) {
                    DB::statement("INSERT INTO `{$backup}` SELECT t.* FROM `{$table}` t LEFT JOIN `{$backup}` b ON b.`id` = t.`id` WHERE b.`id` IS NULL");
                }
                if (DB::table($backup)->count() < $rows) {
                    Log::warning("reapply_the_dead_gifts_schema: the backup of {$table} is incomplete ({$rows} rows), left in place");

                    continue;
                }
            }

            Schema::drop($table);
        }

        DB::statement('DROP VIEW IF EXISTS `rooms_view_with_today_rank`');
    }

    public function down(): void
    {
        if (Schema::hasTable('gifts')) {
            Schema::table('gifts', function (Blueprint $t) {
                Schema::hasColumn('gifts', 'hot') || $t->unsignedInteger('hot')->nullable();
                Schema::hasColumn('gifts', 'international_gift') || $t->boolean('international_gift')->default(false);
            });
            $this->restore('gifts', 'gifts_dropped_columns_backup_20261021', self::GIFT_COLUMNS);
        }

        if (Schema::hasTable('user_luck_profiles')) {
            Schema::table('user_luck_profiles', function (Blueprint $t) {
                Schema::hasColumn('user_luck_profiles', 'medium_wallet_wins') || $t->decimal('medium_wallet_wins', 15, 2)->default(0);
                Schema::hasColumn('user_luck_profiles', 'jackpot_wallet_wins') || $t->decimal('jackpot_wallet_wins', 15, 2)->default(0);
            });
            $this->restore('user_luck_profiles', 'user_luck_profiles_dropped_columns_backup_20261021', self::PROFILE_COLUMNS);
        }

        // the structures the original migrations built, empty; the rows come back from the *_backup_20261021 tables
        if (! Schema::hasTable('fair_luck_loss_ledgers')) {
            Schema::create('fair_luck_loss_ledgers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->bigInteger('contribution_bank')->default(0);
                $table->integer('jackpot_pity')->default(0);
                $table->integer('loss_momentum')->default(0);
                $table->decimal('loss_score', 21, 5)->default(0);
                $table->unsignedInteger('rotation_count')->default(0);
                $table->timestamp('cooldown_until')->nullable();
                $table->timestamp('last_high_multiplier_at')->nullable();
                $table->timestamps();
                $table->index(['cooldown_until', 'loss_score']);
                $table->index('rotation_count');
            });
        }
        if (! Schema::hasTable('fair_luck_daily_stats')) {
            Schema::create('fair_luck_daily_stats', function (Blueprint $table) {
                $table->id();
                $table->date('date');
                $table->unsignedBigInteger('bet_bucket')->default(0);
                $table->unsignedBigInteger('bets_count')->default(0);
                $table->unsignedBigInteger('bets_sum')->default(0);
                $table->unsignedBigInteger('payout_sum')->default(0);
                $table->unsignedBigInteger('winners_count')->default(0);
                $table->decimal('rtp_effective', 8, 4)->default(0);
                $table->json('top_winners')->nullable();
                $table->json('top_losers')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->unique(['date', 'bet_bucket'], 'uq_flds_date_bucket');
                $table->index('date', 'idx_flds_date');
            });
        }
        if (! Schema::hasTable('user_lucky_gift_counts')) {
            Schema::create('user_lucky_gift_counts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->bigInteger('low_price')->nullable();
                $table->bigInteger('mid_price')->nullable();
                $table->bigInteger('high_price')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('user_lucky_gift_reports')) {
            Schema::create('user_lucky_gift_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->double('win')->nullable();
                $table->double('lose')->nullable();
                $table->timestamps();
            });
        }
        foreach (['fair_luck_loss_ledgers', 'fair_luck_daily_stats', 'user_lucky_gift_counts', 'user_lucky_gift_reports'] as $table) {
            $backup = $table . '_backup_20261021';
            if (Schema::hasTable($backup) && ! DB::table($table)->exists()) {
                $this->refill($table, $backup);
            }
        }
    }

    /** the rows of a backup go back by the columns both tables have (the structure just rebuilt is the original one, but a backup is whatever the table was) */
    private function refill(string $table, string $backup): void
    {
        $cols = array_values(array_intersect(Schema::getColumnListing($table), Schema::getColumnListing($backup)));
        if ($cols === []) {
            return;
        }
        $list = implode(', ', array_map(fn (string $c) => "`{$c}`", $cols));
        DB::statement("INSERT INTO `{$table}` ({$list}) SELECT {$list} FROM `{$backup}`");
    }

    /** @param  list<string>  $columns */
    private function restore(string $table, string $backup, array $columns): void
    {
        $present = array_values(array_filter($columns, fn (string $c) => Schema::hasTable($backup) && Schema::hasColumn($backup, $c) && Schema::hasColumn($table, $c)));
        if ($present === []) {
            return;
        }
        $set = implode(', ', array_map(fn (string $c) => "t.`{$c}` = b.`{$c}`", $present));
        DB::statement("UPDATE `{$table}` t JOIN `{$backup}` b ON b.`id` = t.`id` SET {$set}");
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, string>  $hasValue  per column, the WHERE condition that says "this row carries something in it"
     */
    private function dropColumns(string $table, array $columns, string $backup, array $hasValue): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $present = array_values(array_filter($columns, fn (string $c) => Schema::hasColumn($table, $c)));
        if ($present === []) {
            return;
        }

        if (! Schema::hasTable($backup)) {
            $where = implode(' OR ', array_map(fn (string $c) => $hasValue[$c], $present));
            if (DB::table($table)->whereRaw($where)->exists()) {
                $list = implode(', ', array_map(fn (string $c) => "`{$c}`", $present));
                DB::statement("CREATE TABLE `{$backup}` AS SELECT `id`, {$list} FROM `{$table}` WHERE {$where}");
            }
        }

        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
    }
};
