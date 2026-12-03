<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * earned_diamonds got one row per exp action (a purchase, a world-chat message, a reel, a moment, a VIP buy) and nothing ever read
 * it: no screen, report, job or API. The exp itself is users.total_diamond_send, moved by the atomic UPDATE, and is unchanged. The
 * write is gone from the level services, so the table is dropped (a dead table is deleted).
 *
 * When it holds rows they are copied first into earned_diamonds_backup_20261021 (same columns, same ids); the drop is skipped when
 * that copy cannot be made. down() recreates the table and puts the backed-up rows back. Safe to run any number of times.
 */
return new class extends Migration {
    private const TABLE = 'earned_diamonds';

    private const BACKUP = 'earned_diamonds_backup_20261021';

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
            $table->string('action_mode');
            $table->integer('diamonds');
            $table->string('type')->nullable();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();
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
