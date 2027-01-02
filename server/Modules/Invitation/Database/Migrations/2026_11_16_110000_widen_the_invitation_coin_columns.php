<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner rule 11-16: a coin figure holds up to 9e15 (a customer sets $1 = 50 million coins, and a decimal(12,2) stops at 9,999,999,999.99).
 *
 *  - user_code_invitations.invited_charge and .user_percentage (the running totals of what an invitee charged and of the inviter's commission, both
 *    whole coins and both `double`): BIGINT. The rows are copied (id + both values, as they were) to user_code_invitations_totals_backup_20261116 first.
 *  - user_earn_invitations.amount (a commission row, whole coins, decimal(12,2): one row past 9,999,999,999 failed the booking): DECIMAL(20,2), the same
 *    scale, so every stored value is the same number and nothing is rounded. No backup is needed: the change only widens.
 *
 * down() puts the old types back (the totals from the backup when it is there). Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('user_code_invitations') && Schema::hasColumn('user_code_invitations', 'invited_charge')) {
            $type = DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_code_invitations' AND COLUMN_NAME = 'invited_charge'");
            if (strtolower((string) ($type->t ?? '')) !== 'bigint') {
                // DDL commits on MySQL: the copy is made before the columns are touched. Not CREATE TABLE ... AS SELECT (see 2026_10_21_100000).
                if (! Schema::hasTable('user_code_invitations_totals_backup_20261116')) {
                    DB::statement('CREATE TABLE IF NOT EXISTS `user_code_invitations_totals_backup_20261116` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY, `invited_charge` DOUBLE NOT NULL DEFAULT 0, `user_percentage` DOUBLE NOT NULL DEFAULT 0)');
                    DB::statement('INSERT INTO `user_code_invitations_totals_backup_20261116` (`id`, `invited_charge`, `user_percentage`) SELECT `id`, `invited_charge`, `user_percentage` FROM `user_code_invitations`');
                }
                DB::statement('ALTER TABLE `user_code_invitations` MODIFY `invited_charge` BIGINT NOT NULL DEFAULT 0, MODIFY `user_percentage` BIGINT NOT NULL DEFAULT 0');
            }
        }

        if (Schema::hasTable('user_earn_invitations') && Schema::hasColumn('user_earn_invitations', 'amount')) {
            DB::statement('ALTER TABLE `user_earn_invitations` MODIFY `amount` DECIMAL(20,2) NOT NULL');
        }
    }

    /** Puts the old types back; the two totals come back as they were from the backup when there is one. */
    public function down(): void
    {
        if (Schema::hasTable('user_earn_invitations') && Schema::hasColumn('user_earn_invitations', 'amount')) {
            DB::statement('ALTER TABLE `user_earn_invitations` MODIFY `amount` DECIMAL(12,2) NOT NULL');
        }

        if (Schema::hasTable('user_code_invitations') && Schema::hasColumn('user_code_invitations', 'invited_charge')) {
            DB::statement('ALTER TABLE `user_code_invitations` MODIFY `invited_charge` DOUBLE NOT NULL DEFAULT 0, MODIFY `user_percentage` DOUBLE NOT NULL DEFAULT 0');
            if (Schema::hasTable('user_code_invitations_totals_backup_20261116')) {
                DB::statement('UPDATE `user_code_invitations` `t` JOIN `user_code_invitations_totals_backup_20261116` `b` ON `b`.`id` = `t`.`id` SET `t`.`invited_charge` = `b`.`invited_charge`, `t`.`user_percentage` = `b`.`user_percentage`');
            }
        }
    }
};
