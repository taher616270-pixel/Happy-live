<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every panel account signs in with its e-mail (2026_11_06_000000_add_email_to_admin_users), so admin_users.username - the login
 * name of the portals' accounts, and an employee's e-mail copy - has no reader left and goes, with its unique index.
 *
 * Nothing is lost on an install that has accounts: every old login name is copied first into a backup table (id, username), and
 * down() puts the column, its index and the values back. An install with no accounts gets no backup table. An account that has no e-mail yet keeps a NULL there: the old login name is not an e-mail and is not moved
 * into the column; an admin sets the address from the accounts form.
 */
return new class extends Migration
{
    private const BACKUP = 'admin_users_username_backup_20261106';

    public function up(): void
    {
        if (! Schema::hasTable('admin_users') || ! Schema::hasColumn('admin_users', 'username')) {
            return;
        }

        // A fresh install has no accounts and leaves no trace; an install with accounts keeps their old login names in a backup table
        if (DB::table('admin_users')->exists()) {
            if (! Schema::hasTable(self::BACKUP)) {
                Schema::create(self::BACKUP, function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->string('username', 190)->nullable();
                    $table->timestamp('backed_up_at')->useCurrent();
                });
            }
            DB::statement('INSERT IGNORE INTO `' . self::BACKUP . '` (id, username) SELECT id, username FROM admin_users');
        }

        if ($this->hasUsernameIndex()) {
            DB::statement('ALTER TABLE `admin_users` DROP INDEX `admin_users_username_unique`');
        }

        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_users') || Schema::hasColumn('admin_users', 'username')) {
            return;
        }

        DB::statement('ALTER TABLE `admin_users` ADD COLUMN `username` varchar(190) NULL DEFAULT NULL AFTER `id`');

        if (Schema::hasTable(self::BACKUP)) {
            DB::statement('UPDATE `admin_users` u JOIN `' . self::BACKUP . '` b ON b.id = u.id SET u.username = b.username');
        }

        DB::statement('ALTER TABLE `admin_users` ADD UNIQUE INDEX `admin_users_username_unique` (`username`)');
    }

    private function hasUsernameIndex(): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::raw('DATABASE()'))->where('table_name', 'admin_users')->where('index_name', 'admin_users_username_unique')->exists();
    }
};
