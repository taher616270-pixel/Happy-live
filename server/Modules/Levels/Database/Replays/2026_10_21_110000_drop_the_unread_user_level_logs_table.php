<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * user_level_logs had one writer (a level READ wrote the first time a user reached a level) and no reader at all: nothing in the app,
 * the panel or the jobs ever listed it. The write is gone from EloquentUserLevelReader, so the table is dropped (* a dead table is deleted).
 *
 * When it holds rows they are copied first into user_level_logs_backup_20261021 (same columns, same ids); the drop is skipped when
 * that copy cannot be made. Safe to run any number of times.
 */
return new class extends Migration {
    private const TABLE = 'user_level_logs';

    private const BACKUP = 'user_level_logs_backup_20261021';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists() && ! $this->backup()) {
            return;
        }

        Schema::drop(self::TABLE);
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->default(0);
            $table->unsignedTinyInteger('type')->nullable()->default(0);
            $table->unsignedInteger('level')->nullable()->default(0);
            $table->unsignedBigInteger('total')->nullable()->default(0);
            $table->timestamps();
            $table->index('user_id', 'idx_user_level_logs_user_id');
        });

        if (Schema::hasTable(self::BACKUP)) {
            DB::statement('INSERT INTO `' . self::TABLE . '` SELECT * FROM `' . self::BACKUP . '`');
        }
    }

    private function backup(): bool
    {
        if (! Schema::hasTable(self::BACKUP)) {
            DB::statement('CREATE TABLE `' . self::BACKUP . '` LIKE `' . self::TABLE . '`');
        }

        DB::statement('INSERT IGNORE INTO `' . self::BACKUP . '` SELECT * FROM `' . self::TABLE . '`');

        return DB::table(self::BACKUP)->count() >= DB::table(self::TABLE)->count();
    }
};
