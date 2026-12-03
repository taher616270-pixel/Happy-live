<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The panel has no preview session any more (no throwaway "see the panel as this role" account), so admin_users.is_preview and the
 * one-time link columns (preview_token, preview_token_expires_at, with their unique index) have no reader or writer left and go.
 *
 * No account is deleted: a leftover throwaway account keeps its row (it has no e-mail, so nobody can sign in with it) and is
 * removed by hand when an operator decides to. Which rows they were is kept in a backup table (id only, written only when there is
 * one); the one-time link values are secrets and are not copied. down() puts the columns back and re-flags those rows.
 */
return new class extends Migration
{
    private const BACKUP = 'admin_users_is_preview_backup_20261106';

    public function up(): void
    {
        if (! Schema::hasTable('admin_users')) {
            return;
        }

        if (Schema::hasColumn('admin_users', 'is_preview') && DB::table('admin_users')->where('is_preview', 1)->exists()) {
            if (! Schema::hasTable(self::BACKUP)) {
                Schema::create(self::BACKUP, function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->timestamp('backed_up_at')->useCurrent();
                });
            }
            DB::statement('INSERT IGNORE INTO `' . self::BACKUP . '` (id) SELECT id FROM admin_users WHERE is_preview = 1');
        }

        if ($this->hasTokenIndex()) {
            DB::statement('ALTER TABLE `admin_users` DROP INDEX `admin_users_preview_token_unique`');
        }

        foreach (['is_preview', 'preview_token', 'preview_token_expires_at'] as $column) {
            if (Schema::hasColumn('admin_users', $column)) {
                Schema::table('admin_users', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_users')) {
            return;
        }

        if (! Schema::hasColumn('admin_users', 'is_preview')) {
            DB::statement('ALTER TABLE `admin_users` ADD COLUMN `is_preview` tinyint(1) NOT NULL DEFAULT 0');
        }
        if (! Schema::hasColumn('admin_users', 'preview_token')) {
            DB::statement('ALTER TABLE `admin_users` ADD COLUMN `preview_token` char(64) NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `admin_users` ADD UNIQUE INDEX `admin_users_preview_token_unique` (`preview_token`)');
        }
        if (! Schema::hasColumn('admin_users', 'preview_token_expires_at')) {
            DB::statement('ALTER TABLE `admin_users` ADD COLUMN `preview_token_expires_at` timestamp NULL DEFAULT NULL');
        }

        if (Schema::hasTable(self::BACKUP)) {
            DB::statement('UPDATE `admin_users` u JOIN `' . self::BACKUP . '` b ON b.id = u.id SET u.is_preview = 1');
        }
    }

    private function hasTokenIndex(): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::raw('DATABASE()'))->where('table_name', 'admin_users')->where('index_name', 'admin_users_preview_token_unique')->exists();
    }
};
