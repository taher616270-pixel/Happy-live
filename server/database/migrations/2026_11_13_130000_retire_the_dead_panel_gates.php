<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-13 (Meow upgrade rehearsal, Q2): 35 permission rows that no screen, route or menu checks. They came with the old single
 * application (a role could hold them, nothing asked for them) and no feature declares them, so the permission rebuild could not give them a type either.
 * The evidence is a search of the code: complaints, gold-coins, onlineHistory, payment-gat-way, chat-setting, moment-settings, pusher-statistics,
 * profile-switch-users, the singular custom-page (the live gate is `custom-pages`), black-list (only an API path of the voice rooms, no
 * admin screen), account-deletion-requests (its menu row is removed by AdminMenuRebuildSeeder; the screen asks `deleted-accounts`).
 *
 * Taken, each kept first in a table of its own (`<table>_dead_gates_backup_20261113`, added to only for a row it does not hold yet): the permission row,
 * its types, every grant of it to a role or to an account, and the feature_panel_rows rows (kind permission) that record it as a feature's own. Nothing
 * else is read or written: the list is exact slugs, never a pattern (so `custom-pages` and `chat-statistics` stay; `browse-chat-stats` stays too: ChatGroups'
 * own migration moves its grants to `chat.browse-statistics`). PermissionTypeSeeder::RETIRED_SLUGS does NOT name them: a seeder that ran before this
 * migration would delete them with no backup, and nothing declares them, so a reseed cannot bring them back anyway. down() puts every kept row back.
 */
return new class extends Migration
{
    public const SLUGS = [
        'browse-account-deletion-requests',
        'browse-black-list', 'create-black-list', 'edit-black-list', 'delete-black-list', 'show-black-list',
        'browse-chat-setting', 'edit-chat-setting', 'delete-chat-setting',
        'browse-complaints', 'create-complaints', 'edit-complaints', 'delete-complaints', 'show-complaints',
        'browse-custom-page', 'edit-custom-page',
        'browse-gold-coins', 'create-gold-coins', 'edit-gold-coins', 'delete-gold-coins', 'show-gold-coins',
        'browse-moment-settings', 'edit-moment-settings',
        'browse-onlineHistory', 'create-onlineHistory', 'edit-onlineHistory', 'delete-onlineHistory', 'show-onlineHistory',
        'browse-payment-gat-way', 'create-payment-gat-way', 'edit-payment-gat-way', 'delete-payment-gat-way', 'show-payment-gat-way',
        'browse-pusher-statistics',
        'delete-profile-switch-users',
    ];

    private const SUFFIX = '_dead_gates_backup_20261113';

    /** table => the columns that make a row of it the same row */
    private const TABLES = [
        'permission_types' => ['permission_id', 'type'],
        'admin_role_permissions' => ['role_id', 'permission_id'],
        'admin_user_permissions' => ['user_id', 'permission_id'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        $this->takePanelRows();
        $ids = DB::table('admin_permissions')->whereIn('slug', self::SLUGS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }
        $this->keep('admin_permissions', ['id'], 'id', $ids);
        foreach (self::TABLES as $table => $key) {
            if (Schema::hasTable($table)) {
                $this->keep($table, $key, 'permission_id', $ids);
            }
        }
        foreach (array_keys(self::TABLES) as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
        Cache::flush();
    }

    public function down(): void
    {
        foreach (array_merge(['admin_permissions', 'feature_panel_rows'], array_keys(self::TABLES)) as $table) {
            $backup = $table . self::SUFFIX;
            if (Schema::hasTable($table) && Schema::hasTable($backup)) {
                DB::statement('INSERT IGNORE INTO `' . $table . '` SELECT * FROM `' . $backup . '`');
            }
        }
        Cache::flush();
    }

    /** the feature_panel_rows rows that record one of the slugs as a feature's permission: kept whole in the backup (once), then removed */
    private function takePanelRows(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }
        $rows = DB::table('feature_panel_rows')->where('kind', 'permission')->whereIn('ref_key', self::SLUGS);
        if (! $rows->exists()) {
            return;
        }
        $backup = 'feature_panel_rows' . self::SUFFIX;
        if (! Schema::hasTable($backup)) {
            DB::statement('CREATE TABLE `' . $backup . '` AS SELECT * FROM `feature_panel_rows` WHERE 1 = 0');
        }
        $in = implode(',', array_map(fn (string $slug) => DB::getPdo()->quote($slug), self::SLUGS));
        DB::statement('INSERT INTO `' . $backup . '` SELECT t.* FROM `feature_panel_rows` t WHERE t.`kind` = \'permission\' AND t.`ref_key` IN (' . $in . ') AND NOT EXISTS (SELECT 1 FROM `' . $backup . '` b WHERE b.`id` = t.`id`)');
        DB::table('feature_panel_rows')->where('kind', 'permission')->whereIn('ref_key', self::SLUGS)->delete();
    }

    /** the rows of $table whose $column is one of $ids, copied whole to the backup table when it does not hold that row yet */
    private function keep(string $table, array $key, string $column, array $ids): void
    {
        $backup = $table . self::SUFFIX;
        if (! DB::table($table)->whereIn($column, $ids)->exists()) {
            return;
        }
        if (! Schema::hasTable($backup)) {
            DB::statement('CREATE TABLE `' . $backup . '` AS SELECT * FROM `' . $table . '` WHERE 1 = 0');
        }
        $same = implode(' AND ', array_map(fn (string $c) => "b.`{$c}` = t.`{$c}`", $key));
        DB::statement('INSERT INTO `' . $backup . '` SELECT t.* FROM `' . $table . '` t WHERE t.`' . $column . '` IN (' . implode(',', $ids) . ') AND NOT EXISTS (SELECT 1 FROM `' . $backup . '` b WHERE ' . $same . ')');
    }
};
