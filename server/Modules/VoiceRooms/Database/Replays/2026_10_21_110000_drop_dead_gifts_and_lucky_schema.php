<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables, columns and the view of the gifts and the lucky gifts that nothing reads or writes (clean-separation 2026-10-21, the
 * owner's "any dead table and any dead column goes"). A feature's own migrations never drop (the feature contract), so this is the
 * base's, like 2026_10_09_130000_drop_dead_tables_729: every step is guarded by hasTable/hasColumn, so a server without the gifts
 * features skips it, and a server that has them loses only what is listed here.
 *
 * Each name was proven dead by grep over app/, Modules/, routes/, config/, resources/ and the seeders (reads AND writes):
 *  gifts feature
 *   - gift_logs.room_gift_status   a copy of the room-target switch, written on every room gift and read by nobody
 *   - gift_logs.Summited           no reference anywhere (an ancient flag)
 *   - gift_logs.platform_obtain    written as the constant 0.0, read by nobody
 *   - gift_logs.room_boom_level, gift_logs.start_boom_ranking   the room boom keeps its own room_boom_gifts rows now
 *   - gifts.hot, gifts.international_gift   never written by any screen; international_gift only fed an API key the app never reads
 *   - the view rooms_view_with_today_rank   SELECT * over `rooms` (another feature's table), no reader, broken since `rooms` lost columns
 *  lucky gifts add-on
 *   - fair_luck_loss_ledgers, fair_luck_daily_stats, user_lucky_gift_counts, user_lucky_gift_reports   whole tables
 *   - user_luck_profiles.medium_wallet_wins, user_luck_profiles.jackpot_wallet_wins   counters of the retired medium/jackpot wallets
 *  (fairluck_loss_pool_totals was the same case and is gone with 2026_10_09_130000.)
 *
 * Deliberately NOT here: gift_logs.roomowner_obtain. It is never read either, but the owner decided on 2026-09-04 to keep that
 * column and its history ("keep the column and its historical data untouched"); that decision stands.
 *
 * Before a table goes, ALL its rows are copied to <table>_backup_20261021 (an empty table gets no backup). Before columns go, the rows
 * that carry a value in them are copied (id + those columns) to <table>_dropped_columns_backup_20261021. down() puts the structures back
 * (empty, as the original migrations built them) and refills them from the backups.
 *
 * gift_logs is the hottest write table. The drop is the plain ALTER (no ALGORITHM hint: two of the columns are in an index, so INSTANT is
 * not always possible; the engine picks INPLACE or a rebuild) - run it in a window, after a size check.
 */
return new class extends Migration
{
    private const LOG_COLUMNS = ['room_gift_status', 'Summited', 'platform_obtain', 'room_boom_level', 'start_boom_ranking'];

    private const GIFT_COLUMNS = ['hot', 'international_gift'];

    private const PROFILE_COLUMNS = ['medium_wallet_wins', 'jackpot_wallet_wins'];

    private const TABLES = [
        'fair_luck_loss_ledgers',
        'fair_luck_daily_stats',
        'user_lucky_gift_counts',
        'user_lucky_gift_reports',
    ];

    public function up(): void
    {
        $this->dropColumns('gift_logs', self::LOG_COLUMNS, 'gift_logs_dropped_columns_backup_20261021', [
            'room_gift_status' => '`room_gift_status` <> 0',
            'Summited' => '`Summited` <> 0',
            'platform_obtain' => 'COALESCE(`platform_obtain`, 0) <> 0',
            'room_boom_level' => '`room_boom_level` IS NOT NULL',
            'start_boom_ranking' => '`start_boom_ranking` <> 0',
        ]);

        $this->dropColumns('gifts', self::GIFT_COLUMNS, 'gifts_dropped_columns_backup_20261021', [
            'hot' => '`hot` IS NOT NULL',
            'international_gift' => '`international_gift` <> 0',
        ]);

        $this->dropColumns('user_luck_profiles', self::PROFILE_COLUMNS, 'user_luck_profiles_dropped_columns_backup_20261021', [
            'medium_wallet_wins' => 'COALESCE(`medium_wallet_wins`, 0) <> 0',
            'jackpot_wallet_wins' => 'COALESCE(`jackpot_wallet_wins`, 0) <> 0',
        ]);

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $backup = $table . '_backup_20261021';
            if (DB::table($table)->exists() && ! Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `{$backup}` AS SELECT * FROM `{$table}`");
            }

            Schema::drop($table);
        }

        DB::statement('DROP VIEW IF EXISTS `rooms_view_with_today_rank`');
    }

    public function down(): void
    {
        if (Schema::hasTable('gift_logs')) {
            Schema::table('gift_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('gift_logs', 'room_gift_status')) {
                    $table->boolean('room_gift_status')->default(false);
                }
                if (! Schema::hasColumn('gift_logs', 'Summited')) {
                    $table->boolean('Summited')->default(false);
                }
                if (! Schema::hasColumn('gift_logs', 'platform_obtain')) {
                    $table->decimal('platform_obtain', 12, 2)->unsigned()->nullable();
                }
                if (! Schema::hasColumn('gift_logs', 'room_boom_level')) {
                    $table->tinyInteger('room_boom_level')->nullable();
                }
                if (! Schema::hasColumn('gift_logs', 'start_boom_ranking')) {
                    $table->boolean('start_boom_ranking')->default(false);
                }
            });
            $this->restore('gift_logs', 'gift_logs_dropped_columns_backup_20261021', self::LOG_COLUMNS);
        }

        if (Schema::hasTable('gifts')) {
            Schema::table('gifts', function (Blueprint $table) {
                if (! Schema::hasColumn('gifts', 'hot')) {
                    $table->unsignedInteger('hot')->nullable();
                }
                if (! Schema::hasColumn('gifts', 'international_gift')) {
                    $table->boolean('international_gift')->default(false);
                }
            });
            $this->restore('gifts', 'gifts_dropped_columns_backup_20261021', self::GIFT_COLUMNS);
        }

        if (Schema::hasTable('user_luck_profiles')) {
            Schema::table('user_luck_profiles', function (Blueprint $table) {
                if (! Schema::hasColumn('user_luck_profiles', 'medium_wallet_wins')) {
                    $table->decimal('medium_wallet_wins', 15, 2)->default(0)->after('total_profit');
                }
                if (! Schema::hasColumn('user_luck_profiles', 'jackpot_wallet_wins')) {
                    $table->decimal('jackpot_wallet_wins', 15, 2)->default(0)->after('medium_wallet_wins');
                }
            });
            $this->restore('user_luck_profiles', 'user_luck_profiles_dropped_columns_backup_20261021', self::PROFILE_COLUMNS);
        }

        // the structures the original migrations built, empty; the rows come back from the *_backup_20261021 tables
        if (Schema::hasTable('users') && ! Schema::hasTable('fair_luck_loss_ledgers')) {
            Schema::create('fair_luck_loss_ledgers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->bigInteger('contribution_bank')->default(0);
                $table->integer('jackpot_pity')->default(0);
                $table->integer('loss_momentum')->default(0);
                $table->decimal('loss_score', 14, 5)->default(0);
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
        if (Schema::hasTable('users') && ! Schema::hasTable('user_lucky_gift_counts')) {
            Schema::create('user_lucky_gift_counts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->nullable()->onDelete('cascade');
                $table->integer('low_price')->nullable();
                $table->integer('mid_price')->nullable();
                $table->integer('high_price')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('users') && ! Schema::hasTable('user_lucky_gift_reports')) {
            Schema::create('user_lucky_gift_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->double('win')->nullable();
                $table->double('lose')->nullable();
                $table->timestamps();
            });
        }

        foreach (self::TABLES as $table) {
            $backup = $table . '_backup_20261021';
            if (Schema::hasTable($table) && Schema::hasTable($backup) && ! DB::table($table)->exists()) {
                DB::statement("INSERT INTO `{$table}` SELECT * FROM `{$backup}`");
            }
        }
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

        // no ALGORITHM hint: room_boom_level / start_boom_ranking sit in gift_logs_room_boom_idx, and the engine (MySQL 8 or MariaDB) knows best
        // whether it can do the drop in place; the plain ALTER is correct on both.
        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($present));
    }

    /** @param  list<string>  $columns */
    private function restore(string $table, string $backup, array $columns): void
    {
        if (! Schema::hasTable($backup)) {
            return;
        }

        $present = array_values(array_filter($columns, fn (string $c) => Schema::hasColumn($backup, $c) && Schema::hasColumn($table, $c)));
        if ($present === []) {
            return;
        }

        $set = implode(', ', array_map(fn (string $c) => "t.`{$c}` = b.`{$c}`", $present));
        DB::statement("UPDATE `{$table}` t JOIN `{$backup}` b ON b.`id` = t.`id` SET {$set}");
    }
};
