<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 11-12: an agency application is approved or refused by the platform admin from the panel, never by a country account (nor by a
 * BD). The country portal's request screen is gone (agencies 1.7.21), and so are the three slugs of it a country role could hold:
 * browse-request-agencies, accept-agency-request-agencies, refuse-agency-request-agencies.
 *
 * Taken, each kept first:
 *  - their `permission_types` rows of type country (what makes them grantable to a country role): permission_types_country_requests_backup_20261112;
 *  - their grants to the country role and to the roles a country account made for its assistants (admin_roles.admin_id = a country or
 *    sub country account): admin_role_permissions_country_requests_backup_20261112; those accounts' cached permission sets are dropped.
 * The platform admin's grants and the permissions themselves stay. A second run keeps nothing twice; down() puts each row back once.
 */
return new class extends Migration {
    private const SLUGS = ['browse-request-agencies', 'accept-agency-request-agencies', 'refuse-agency-request-agencies'];

    private const TYPES_BACKUP = 'permission_types_country_requests_backup_20261112';

    private const GRANTS_BACKUP = 'admin_role_permissions_country_requests_backup_20261112';

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        $permissions = DB::table('admin_permissions')->whereIn('slug', self::SLUGS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($permissions === []) {
            return;
        }
        $in = implode(',', $permissions);

        if (Schema::hasTable('permission_types')) {
            $this->keep('permission_types', self::TYPES_BACKUP, "t.`permission_id` IN ({$in}) AND t.`type` = 'country'", ['permission_id', 'type']);
            DB::table('permission_types')->whereIn('permission_id', $permissions)->where('type', 'country')->delete();
        }

        if (Schema::hasTable('admin_role_permissions') && Schema::hasTable('admin_roles')) {
            $roles = $this->countryRoleIds();
            if ($roles !== []) {
                $roleIn = implode(',', $roles);
                $this->keep('admin_role_permissions', self::GRANTS_BACKUP, "t.`permission_id` IN ({$in}) AND t.`role_id` IN ({$roleIn})", ['role_id', 'permission_id']);
                DB::table('admin_role_permissions')->whereIn('permission_id', $permissions)->whereIn('role_id', $roles)->delete();
                $this->forgetHolders($roles);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TYPES_BACKUP) && Schema::hasTable('permission_types')) {
            $this->restore('permission_types', self::TYPES_BACKUP, ['permission_id', 'type']);
        }
        if (Schema::hasTable(self::GRANTS_BACKUP) && Schema::hasTable('admin_role_permissions')) {
            $this->restore('admin_role_permissions', self::GRANTS_BACKUP, ['role_id', 'permission_id']);
            $this->forgetHolders(DB::table(self::GRANTS_BACKUP)->pluck('role_id')->map(fn ($id) => (int) $id)->unique()->all());
        }
    }

    /** the country role and the roles a country / sub country account made @return list<int> */
    private function countryRoleIds(): array
    {
        $accounts = Schema::hasTable('admin_users')
            ? DB::table('admin_users')->whereIn('type', ['country', 'sub_country'])->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        return DB::table('admin_roles')
            ->where(fn ($q) => $q->where('slug', 'country')->when($accounts !== [] && Schema::hasColumn('admin_roles', 'admin_id'), fn ($q) => $q->orWhereIn('admin_id', $accounts)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function forgetHolders(array $roles): void
    {
        if ($roles === [] || ! Schema::hasTable('admin_role_users')) {
            return;
        }
        foreach (DB::table('admin_role_users')->whereIn('role_id', $roles)->pluck('user_id')->unique() as $id) {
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

    private function restore(string $table, string $backup, array $key): void
    {
        $same = implode(' AND ', array_map(fn (string $c) => "t.`{$c}` = b.`{$c}`", $key));
        DB::statement('INSERT INTO `' . $table . '` SELECT b.* FROM `' . $backup . '` b WHERE NOT EXISTS (SELECT 1 FROM `' . $table . '` t WHERE ' . $same . ')');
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
