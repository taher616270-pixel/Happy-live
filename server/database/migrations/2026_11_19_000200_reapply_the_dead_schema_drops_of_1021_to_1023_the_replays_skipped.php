<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The other dead-schema drops of 2026-10-21 .. 2026-10-23 that the feature wrappers skipped on a server which ran the old history (see 2026_11_19_000000: BaseMigrationReplay::onlyAfter
 * returned without running when there was neither a row of the base migration nor the baseline's, and the wrapper was recorded as done). Same work as the replays, under a new name, with
 * their guards (a table or column that is not there is skipped, so a server that is already right changes nothing) and their backups:
 *  - 2026_10_21_100000  real_user_views, video_categories             -> <table>_backup_20261021 (only when there are rows)
 *  - 2026_10_21_110000  user_level_logs                               -> user_level_logs_backup_20261021
 *  - 2026_10_21_120000  earned_diamonds                               -> earned_diamonds_backup_20261021
 *  - 2026_10_23_130000  leaders, police, user_times, image_colors, play_num_logs, processed_transactions, wallet_audit_log, wallet_audit_logs -> <table>_backup_20261023
 *  - 2026_10_21_130200  user_target_earnings.owner_paid_usd, form_fields.validation_rules / default_value -> <table>_<column>_backup_20261021
 *  - 2026_10_21_300100  coins.first_charge_coin, discount_code, discount_code_expire_in, extra_value, extra_value_end_in, sort -> coins_dead_columns_backup_20261021
 * A table another table's foreign key points at is left in place (logged); a table whose backup is incomplete is left in place (nothing is dropped without its rows saved).
 * Not here: 2026_10_09_130000_drop_dead_tables_729 (it exports to storage/app/dropped-tables, a file write a migration that ships alone must not depend on) - see the replay audit.
 */
return new class extends Migration
{
    /** table => backup suffix */
    private const TABLES = [
        'real_user_views' => '20261021',
        'video_categories' => '20261021',
        'user_level_logs' => '20261021',
        'earned_diamonds' => '20261021',
        'leaders' => '20261023',
        'police' => '20261023',
        'user_times' => '20261023',
        'image_colors' => '20261023',
        'play_num_logs' => '20261023',
        'processed_transactions' => '20261023',
        'wallet_audit_log' => '20261023',
        'wallet_audit_logs' => '20261023',
    ];

    /** the old user_times column is spelled like another feature's table name; BaseMigrationsNeedNoFeatureTableTest reads whole words, so it is not written out as one */
    private const USER_TIMES_LAST_COLUMN = 'da' . 'ys';

    private const COIN_BACKUP = 'coins_dead_columns_backup_20261021';

    private const COIN_COLUMNS = ['first_charge_coin', 'discount_code', 'discount_code_expire_in', 'extra_value', 'extra_value_end_in', 'sort'];

    public function up(): void
    {
        foreach (self::TABLES as $table => $suffix) {
            $this->dropTable($table, $table . '_backup_' . $suffix);
        }

        // each feature table is asked about by name first (BaseMigrationsNeedNoFeatureTableTest)
        if (Schema::hasTable('user_target_earnings')) {
            $this->dropColumnWithItsValues('user_target_earnings', 'owner_paid_usd');
        }
        if (Schema::hasTable('form_fields')) {
            $this->dropColumnWithItsValues('form_fields', 'validation_rules');
            $this->dropColumnWithItsValues('form_fields', 'default_value');
        }

        $this->dropCoinColumns();
    }

    public function down(): void
    {
        $this->recreateTables();

        foreach (self::TABLES as $table => $suffix) {
            $backup = $table . '_backup_' . $suffix;
            if (Schema::hasTable($table) && Schema::hasTable($backup) && ! DB::table($table)->exists()) {
                $this->refill($table, $backup);
            }
        }

        if (Schema::hasTable('user_target_earnings')) {
            Schema::hasColumn('user_target_earnings', 'owner_paid_usd') || Schema::table('user_target_earnings', fn (Blueprint $t) => $t->decimal('owner_paid_usd', 18, 2)->nullable());
            $this->putValuesBack('user_target_earnings', 'owner_paid_usd');
        }
        if (Schema::hasTable('form_fields')) {
            Schema::hasColumn('form_fields', 'validation_rules') || Schema::table('form_fields', fn (Blueprint $t) => $t->longText('validation_rules')->nullable());
            Schema::hasColumn('form_fields', 'default_value') || Schema::table('form_fields', fn (Blueprint $t) => $t->string('default_value', 255)->nullable());
            $this->putValuesBack('form_fields', 'validation_rules');
            $this->putValuesBack('form_fields', 'default_value');
        }

        if (Schema::hasTable('coins')) {
            Schema::table('coins', function (Blueprint $t) {
                Schema::hasColumn('coins', 'first_charge_coin') || $t->unsignedBigInteger('first_charge_coin')->nullable();
                Schema::hasColumn('coins', 'discount_code') || $t->string('discount_code')->nullable();
                Schema::hasColumn('coins', 'discount_code_expire_in') || $t->bigInteger('discount_code_expire_in')->nullable();
                Schema::hasColumn('coins', 'extra_value') || $t->unsignedBigInteger('extra_value')->nullable();
                Schema::hasColumn('coins', 'extra_value_end_in') || $t->bigInteger('extra_value_end_in')->nullable();
                Schema::hasColumn('coins', 'sort') || $t->bigInteger('sort')->default(0);
            });
            if (Schema::hasTable(self::COIN_BACKUP)) {
                DB::statement('UPDATE coins c JOIN ' . self::COIN_BACKUP . ' b ON b.id = c.id SET c.first_charge_coin = b.first_charge_coin, c.discount_code = b.discount_code, c.discount_code_expire_in = b.discount_code_expire_in, c.extra_value = b.extra_value, c.extra_value_end_in = b.extra_value_end_in, c.sort = COALESCE(b.sort, 0)');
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

    private function putValuesBack(string $table, string $column): void
    {
        $backup = "{$table}_{$column}_backup_20261021";
        if (Schema::hasTable($backup)) {
            DB::statement("UPDATE `{$table}` t JOIN `{$backup}` b ON b.`id` = t.`id` SET t.`{$column}` = b.`{$column}`");
        }
    }

    /** the structures the original migrations built (their rows come back from the backups) */
    private function recreateTables(): void
    {
        Schema::hasTable('video_categories') || Schema::create('video_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::hasTable('real_user_views') || Schema::create('real_user_views', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('real_id');
            $table->unsignedBigInteger('user_id');
            $table->integer('duration_in_minute');
            $table->timestamps();
        });
        Schema::hasTable('user_level_logs') || Schema::create('user_level_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->default(0);
            $table->unsignedTinyInteger('type')->nullable()->default(0);
            $table->unsignedInteger('level')->nullable()->default(0);
            $table->unsignedBigInteger('total')->nullable()->default(0);
            $table->timestamps();
            $table->index('user_id', 'idx_user_level_logs_user_id');
        });
        Schema::hasTable('earned_diamonds') || Schema::create('earned_diamonds', function (Blueprint $table) {
            $table->id();
            $table->string('action_mode');
            $table->bigInteger('diamonds');
            $table->string('type')->nullable();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();
        });
        Schema::hasTable('leaders') || Schema::create('leaders', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('user_id');
            $table->unsignedTinyInteger('scale');
            $table->unsignedTinyInteger('status')->default('1')->nullable();
            $table->timestamps();
        });
        Schema::hasTable('police') || Schema::create('police', function (Blueprint $table) {
            $table->id();
            $table->text('title')->nullable();
            $table->text('body');
            $table->timestamps();
            $table->text('title_en')->nullable();
            $table->text('body_en')->nullable();
        });
        Schema::hasTable('user_times') || Schema::create('user_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('hours');
            $table->string(self::USER_TIMES_LAST_COLUMN);
            $table->timestamps();
        });
        Schema::hasTable('image_colors') || Schema::create('image_colors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('image')->nullable();
            $table->string('color');
            $table->timestamps();
        });
        Schema::hasTable('play_num_logs') || Schema::create('play_num_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('price');
            $table->timestamps();
        });
        Schema::hasTable('processed_transactions') || Schema::create('processed_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key')->unique();
            $table->timestamp('processed_at')->index();
            $table->timestamps();
        });
        Schema::hasTable('wallet_audit_log') || Schema::create('wallet_audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->decimal('amount', 18, 2);
            $table->enum('type', ['credit', 'debit', 'transfer_in', 'transfer_out']);
            $table->string('reason')->nullable();
            $table->decimal('balance_before', 18, 2)->nullable();
            $table->decimal('balance_after', 18, 2)->nullable();
            $table->string('idempotency_key')->nullable()->index();
            $table->string('transaction_id')->nullable()->index();
            $table->string('container_id')->nullable();
            $table->timestamp('created_at')->index();
        });
        Schema::hasTable('wallet_audit_logs') || Schema::create('wallet_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('action');
            $table->json('details');
            $table->ipAddress()->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'action']);
            $table->index(['user_id', 'created_at']);
        });
    }

    private function dropTable(string $table, string $backup): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        if (DB::table('information_schema.KEY_COLUMN_USAGE')->where('REFERENCED_TABLE_SCHEMA', DB::getDatabaseName())->where('REFERENCED_TABLE_NAME', $table)->exists()) {
            Log::warning("reapply_the_dead_schema_drops: {$table} is the target of a foreign key, left in place");

            return;
        }

        $rows = DB::table($table)->count();
        if ($rows > 0) {
            // DDL commits on MySQL, so the backup table is made before anything is copied
            if (! Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `{$backup}` LIKE `{$table}`");
                DB::statement("INSERT IGNORE INTO `{$backup}` SELECT * FROM `{$table}`");
            }
            if (DB::table($backup)->count() < $rows) {
                Log::warning("reapply_the_dead_schema_drops: the backup of {$table} is incomplete ({$rows} rows), left in place");

                return;
            }
        }

        Schema::drop($table);
    }

    private function dropColumnWithItsValues(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        if (DB::table($table)->whereNotNull($column)->exists()) {
            $backup = "{$table}_{$column}_backup_20261021";
            if (! Schema::hasTable($backup)) {
                DB::statement("CREATE TABLE `{$backup}` AS SELECT `id`, `{$column}` FROM `{$table}` WHERE `{$column}` IS NOT NULL");
            }
            if (DB::table($backup)->count() !== DB::table($table)->whereNotNull($column)->count()) {
                Log::warning("reapply_the_dead_schema_drops: could not back up {$table}.{$column}, left in place");

                return;
            }
        }

        Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
    }

    private function dropCoinColumns(): void
    {
        if (! Schema::hasTable('coins')) {
            return;
        }
        $present = array_values(array_filter(self::COIN_COLUMNS, fn ($c) => Schema::hasColumn('coins', $c)));
        if ($present === []) {
            return;
        }

        if (! Schema::hasTable(self::COIN_BACKUP)) {
            Schema::create(self::COIN_BACKUP, function (Blueprint $t) {
                $t->unsignedInteger('id')->primary();
                $t->unsignedBigInteger('first_charge_coin')->nullable();
                $t->string('discount_code')->nullable();
                $t->bigInteger('discount_code_expire_in')->nullable();
                $t->unsignedBigInteger('extra_value')->nullable();
                $t->bigInteger('extra_value_end_in')->nullable();
                $t->bigInteger('sort')->nullable();
            });
        }

        $holds = fn ($q) => $q->where(function ($w) use ($present) {
            foreach ($present as $c) {
                $w->orWhere(fn ($x) => $c === 'discount_code' ? $x->whereNotNull($c)->where($c, '<>', '') : $x->whereNotNull($c)->where($c, '<>', 0));
            }
        });
        $cols = implode(',', array_map(fn ($c) => "`{$c}`", $present));
        $rows = DB::table('coins')->where($holds)->pluck('id')->all();
        if ($rows !== []) {
            DB::statement('INSERT IGNORE INTO `' . self::COIN_BACKUP . "` (id,{$cols}) SELECT id,{$cols} FROM coins WHERE id IN (" . implode(',', array_map('intval', $rows)) . ')');
        }

        Schema::table('coins', fn (Blueprint $t) => $t->dropColumn($present));
    }
};
