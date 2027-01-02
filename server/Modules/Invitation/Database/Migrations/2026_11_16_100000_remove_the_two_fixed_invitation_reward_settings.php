<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two fixed join rewards of the invitation code are gone (owner, 11-16): fake accounts entered codes and were paid coins for nothing. Their two
 * settings rows of `configs` (invitation_host_reward, invitation_invitee_reward) are copied whole to `configs_invitation_rewards_backup_20261116`
 * (the same columns as configs, made only when a row is there to keep) and deleted. down() puts the rows back from the copy; nothing reads them either way.
 *
 * Nothing else is touched: the commission percentage, its days and the withdrawal limit stay, and so do the rows of user_earn_invitations (the
 * history of what was paid; a reward row nobody had claimed stays too, and nothing pays it any more). Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('configs')) {
            return;
        }

        if (DB::table('configs')->whereIn('name', ['invitation_host_reward', 'invitation_invitee_reward'])->exists()) {
            // DDL commits on MySQL: the copy is made before a row is deleted. Not CREATE TABLE ... AS SELECT (see 2026_10_21_100000).
            if (! Schema::hasTable('configs_invitation_rewards_backup_20261116')) {
                DB::statement('CREATE TABLE IF NOT EXISTS `configs_invitation_rewards_backup_20261116` LIKE `configs`');
            }
            DB::statement("INSERT IGNORE INTO `configs_invitation_rewards_backup_20261116` SELECT * FROM `configs` WHERE `name` IN ('invitation_host_reward', 'invitation_invitee_reward')");
            DB::table('configs')->whereIn('name', ['invitation_host_reward', 'invitation_invitee_reward'])->delete();
        }

        Cache::forget('all_configs');
    }

    /** Puts the two rows back from the copy (a row that is there already is left as it is). */
    public function down(): void
    {
        if (Schema::hasTable('configs') && Schema::hasTable('configs_invitation_rewards_backup_20261116')) {
            DB::statement('INSERT IGNORE INTO `configs` SELECT * FROM `configs_invitation_rewards_backup_20261116`');
        }

        Cache::forget('all_configs');
    }
};
