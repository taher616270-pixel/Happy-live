<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 11-12: the agency has no panel ("cleaned, not hidden"). Its leftovers under the platform admin's prefix are gone in agencies
 * 1.7.22 - admin/ag (the info box of the signed-in account's own agency) and admin/ag/ag-req (the join requests of the agency the
 * signed-in account owns) - and so are the permissions only they checked: agent-request and agent-home, every verb.
 *
 * Taken, each kept first in a backup table of its own: the permission rows, their grants to roles and to accounts, their permission types
 * and the add-on's record of them (feature_panel_rows); the cached permission sets of the holders are dropped. A second run keeps nothing
 * twice; down() puts each row back once.
 */
return new class extends Migration {
    private const SLUGS = [
        'browse-agent-request', 'show-agent-request', 'create-agent-request', 'edit-agent-request', 'delete-agent-request',
        'browse-agent-home', 'show-agent-home', 'create-agent-home', 'edit-agent-home', 'delete-agent-home',
    ];

    /** table => [backup, the key a row is the same by] - restored in this order, the permissions first */
    private const TABLES = [
        'admin_permissions' => ['admin_permissions_agency_panel_backup_20261112', ['id']],
        'admin_role_permissions' => ['admin_role_permissions_agency_panel_backup_20261112', ['role_id', 'permission_id']],
        'admin_user_permissions' => ['admin_user_permissions_agency_panel_backup_20261112', ['user_id', 'permission_id']],
        'permission_types' => ['permission_types_agency_panel_backup_20261112', ['permission_id', 'type']],
        'feature_panel_rows' => ['feature_panel_rows_agency_panel_backup_20261112', ['feature_slug', 'kind', 'ref_key']],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        $ids = DB::table('admin_permissions')->whereIn('slug', self::SLUGS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return;
        }
        $in = implode(',', $ids);
        $slugs = implode(',', array_map(fn (string $s) => DB::getPdo()->quote($s), self::SLUGS));
        $holders = $this->holders($ids);

        foreach (self::TABLES as $table => [$backup, $key]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $where = match ($table) {
                'admin_permissions' => "t.`id` IN ({$in})",
                'feature_panel_rows' => "t.`feature_slug` = 'agencies' AND t.`kind` = 'permission' AND t.`ref_key` IN ({$slugs})",
                default => "t.`permission_id` IN ({$in})",
            };
            $this->keep($table, $backup, $where, $key);
        }
        foreach (['admin_role_permissions', 'admin_user_permissions', 'permission_types'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('feature_slug', 'agencies')->where('kind', 'permission')->whereIn('ref_key', self::SLUGS)->delete();
        }
        DB::table('admin_permissions')->whereIn('id', $ids)->delete();
        $this->forget($holders);
    }

    /**
     * Puts back what up() took, only where it still fits (Youssef's review of B5): a slug made again meanwhile under another id keeps the new
     * row, and the old row with everything hanging on it stays in the backup; a grant goes back only to a role or an account that still exists.
     */
    public function down(): void
    {
        [$permissions] = self::TABLES['admin_permissions'];
        if (! Schema::hasTable($permissions) || ! Schema::hasTable('admin_permissions')) {
            return;
        }
        $this->restore('admin_permissions', $permissions, ['id'], 'NOT EXISTS (SELECT 1 FROM `admin_permissions` s WHERE s.`slug` = b.`slug`)');
        $back = DB::table('admin_permissions as t')->join($permissions . ' as b', fn ($j) => $j->on('t.id', '=', 'b.id')->on('t.slug', '=', 'b.slug'))
            ->pluck('t.id')->map(fn ($id) => (int) $id)->all();
        if ($back === []) {
            return;
        }
        $in = implode(',', $back);
        $owners = [
            'admin_role_permissions' => "b.`permission_id` IN ({$in}) AND EXISTS (SELECT 1 FROM `admin_roles` r WHERE r.`id` = b.`role_id`)",
            'admin_user_permissions' => "b.`permission_id` IN ({$in}) AND EXISTS (SELECT 1 FROM `admin_users` u WHERE u.`id` = b.`user_id`)",
            'permission_types' => "b.`permission_id` IN ({$in})",
            'feature_panel_rows' => "b.`ref_id` IN ({$in})",
        ];
        foreach ($owners as $table => $where) {
            [$backup, $key] = self::TABLES[$table];
            if (Schema::hasTable($backup) && Schema::hasTable($table)) {
                $this->restore($table, $backup, $key, $where);
            }
        }
        $this->forget($this->holders($back));
    }

    /** the accounts that hold one of the permissions, directly or through a role @return list<int> */
    private function holders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $direct = Schema::hasTable('admin_user_permissions') ? DB::table('admin_user_permissions')->whereIn('permission_id', $ids)->pluck('user_id')->all() : [];
        $viaRole = Schema::hasTable('admin_role_permissions') && Schema::hasTable('admin_role_users')
            ? DB::table('admin_role_users')->whereIn('role_id', DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->select('role_id'))->pluck('user_id')->all()
            : [];

        return array_values(array_unique(array_map('intval', array_merge($direct, $viaRole))));
    }

    private function forget(array $accounts): void
    {
        foreach ($accounts as $id) {
            $this->forgetCachedPermissionsOf((int) $id);
        }
    }

    private function keep(string $table, string $backup, string $where, array $key): void
    {
        if (! Schema::hasTable($backup)) {
            DB::statement('CREATE TABLE `' . $backup . '` AS SELECT * FROM `' . $table . '` WHERE 1 = 0');
        }
        $same = implode(' AND ', array_map(fn (string $c) => "b.`{$c}` = t.`{$c}`", $key));
        DB::statement('INSERT INTO `' . $backup . '` SELECT t.* FROM `' . $table . '` t WHERE ' . $where . ' AND NOT EXISTS (SELECT 1 FROM `' . $backup . '` b WHERE ' . $same . ')');
    }

    private function restore(string $table, string $backup, array $key, string $where): void
    {
        $same = implode(' AND ', array_map(fn (string $c) => "t.`{$c}` = b.`{$c}`", $key));
        DB::statement('INSERT INTO `' . $table . '` SELECT b.* FROM `' . $backup . '` b WHERE ' . $where . ' AND NOT EXISTS (SELECT 1 FROM `' . $table . '` t WHERE ' . $same . ')');
    }

    /**
     * Forgets the panel's cached permission sets of one account: App\Models\Admin::forgetCachedPermissionsFor written out, the same four keys
     * under the same version key, because a migration runs with nothing but the database (MigrationsDoNotDependOnApplicationCodeTest).
     */
    private function forgetCachedPermissionsOf(int|string $adminId): void
    {
        $version = Cache::get('admin_perm_cache_version', 1);

        Cache::forget("admin_user_permissions_{$adminId}_v{$version}");
        Cache::forget("user_permissions_{$adminId}_v{$version}");
        Cache::forget("admin_user_permissions_{$adminId}");
        Cache::forget("user_permissions_{$adminId}");
    }
};
