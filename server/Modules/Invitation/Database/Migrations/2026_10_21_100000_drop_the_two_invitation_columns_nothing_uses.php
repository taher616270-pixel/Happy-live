<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two columns of the invitation tables that no code reads or writes any more:
 *
 *  - user_code_invitations.code: the old "generate me a code" route (create-code-invitation) was its only writer and is gone;
 *    redeeming looks the inviter up by his uuid, and the code the invitee typed travels in the InvitationAccepted event.
 *  - user_earn_invitations.meta: InvitationEarningHelper::addEarning never passed it, so it was NULL on every row ever written.
 *
 * Before a column goes, every row that holds a value in it is copied to `<table>_<column>_backup_20261021` (id + the value;
 * made only when there is something to keep). down() puts the columns back and the values with them. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('user_code_invitations') && Schema::hasColumn('user_code_invitations', 'code')) {
            // DDL commits on MySQL: the backup is made before the column is touched, and only when a row holds a value.
            // Not CREATE TABLE ... AS SELECT: MySQL 8 with enforce_gtid_consistency refuses it on the older 8.0 releases.
            if (DB::table('user_code_invitations')->whereNotNull('code')->exists() && ! Schema::hasTable('user_code_invitations_code_backup_20261021')) {
                DB::statement('CREATE TABLE `user_code_invitations_code_backup_20261021` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY, `code` VARCHAR(255) NULL)');
                DB::statement('INSERT INTO `user_code_invitations_code_backup_20261021` (`id`, `code`) SELECT `id`, `code` FROM `user_code_invitations` WHERE `code` IS NOT NULL');
            }
            Schema::table('user_code_invitations', fn (Blueprint $t) => $t->dropColumn('code'));
        }

        if (Schema::hasTable('user_earn_invitations') && Schema::hasColumn('user_earn_invitations', 'meta')) {
            if (DB::table('user_earn_invitations')->whereNotNull('meta')->exists() && ! Schema::hasTable('user_earn_invitations_meta_backup_20261021')) {
                DB::statement('CREATE TABLE `user_earn_invitations_meta_backup_20261021` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY, `meta` JSON NULL)');
                DB::statement('INSERT INTO `user_earn_invitations_meta_backup_20261021` (`id`, `meta`) SELECT `id`, `meta` FROM `user_earn_invitations` WHERE `meta` IS NOT NULL');
            }
            Schema::table('user_earn_invitations', fn (Blueprint $t) => $t->dropColumn('meta'));
        }
    }

    /** Puts the columns back (nullable) and refills them from the backups when there are any. */
    public function down(): void
    {
        if (Schema::hasTable('user_code_invitations') && ! Schema::hasColumn('user_code_invitations', 'code')) {
            Schema::table('user_code_invitations', fn (Blueprint $t) => $t->string('code')->nullable());
            if (Schema::hasTable('user_code_invitations_code_backup_20261021')) {
                DB::statement('UPDATE `user_code_invitations` `t` JOIN `user_code_invitations_code_backup_20261021` `b` ON `b`.`id` = `t`.`id` SET `t`.`code` = `b`.`code`');
            }
        }

        if (Schema::hasTable('user_earn_invitations') && ! Schema::hasColumn('user_earn_invitations', 'meta')) {
            Schema::table('user_earn_invitations', fn (Blueprint $t) => $t->json('meta')->nullable());
            if (Schema::hasTable('user_earn_invitations_meta_backup_20261021')) {
                DB::statement('UPDATE `user_earn_invitations` `t` JOIN `user_earn_invitations_meta_backup_20261021` `b` ON `b`.`id` = `t`.`id` SET `t`.`meta` = `b`.`meta`');
            }
        }
    }
};
