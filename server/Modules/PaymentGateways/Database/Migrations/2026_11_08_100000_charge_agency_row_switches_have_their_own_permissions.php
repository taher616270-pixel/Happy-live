<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The charge agencies list has two switches on its rows (on/off and the verified mark), each gated by its own declared permission.
 * Before, both were fields of the form and needed only edit-charge-agency, so every role that held that one keeps both switches:
 * the new permissions are planted (insert-if-missing) and granted to the roles holding edit-charge-agency, with its type tags.
 * Nothing else is touched; safe to run any number of times.
 */
return new class extends Migration
{
    private const SLUGS = [
        'switch-status-charge-agency' => 'Switch status charge agency',
        'switch-trusted-charge-agency' => 'Switch trusted charge agency',
    ];

    private const FROM = 'edit-charge-agency';

    private const TABLES = ['admin_permissions', 'permission_types', 'admin_role_permissions'];

    public function up(): void
    {
        if (! $this->ready()) {
            return;
        }
        $from = DB::table('admin_permissions')->where('slug', self::FROM)->first();

        foreach (self::SLUGS as $slug => $name) {
            DB::table('admin_permissions')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'category' => $from->category ?? 'Charging Agencies', 'created_at' => now(), 'updated_at' => now()]
            );
            if ($from === null) {
                continue;
            }
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            foreach (DB::table('permission_types')->where('permission_id', $from->id)->pluck('type') as $type) {
                DB::table('permission_types')->updateOrInsert(['permission_id' => $id, 'type' => $type], ['created_at' => now(), 'updated_at' => now()]);
            }
            foreach (DB::table('admin_role_permissions')->where('permission_id', $from->id)->pluck('role_id') as $roleId) {
                DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $id], ['created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->flush();
    }

    /** The permissions and their grants stay: roles hold them now, and a rollback must not take a grant away. */
    public function down(): void
    {
    }

    private function ready(): bool
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    private function flush(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
