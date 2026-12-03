<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GUARDED_TABLES = [
        'admin_permissions',
        'permission_types',
        'admin_role_permissions',
        'admin_roles',
        'admin_menu',
        'admin_role_menu',
        'chat_groups',
    ];

    private const CATEGORY = 'Group chat';

    private const PERMISSION_KEY = 'chat-group';

    private const VERBS = ['browse', 'edit', 'delete'];

    private const SECTION_TITLE = 'Chat & Groups';

    private const SECTION_ICON = 'fa-comments';

    private const CHILDREN = [
        'chat-groups'         => ['Groups', 'browse-chat-group'],
        'chat-group-messages' => ['Group Messages', 'browse-chat-group'],
    ];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $ids = $this->seedPermissions();
        $this->grantToPm($ids);
        $this->seedMenuRows();

        if ($ids !== []) {
            $this->flushAdminPermissionCaches();
        }
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        if (Schema::hasTable('admin_menu')) {
            $menuIds = DB::table('admin_menu')
                ->whereIn('uri', array_keys(self::CHILDREN))
                ->pluck('id')
                ->all();

            $rootId = DB::table('admin_menu')
                ->where('parent_id', 0)
                ->where('title', self::SECTION_TITLE)
                ->whereNull('uri')
                ->value('id');

            if ($rootId) {
                $menuIds[] = $rootId;
            }

            if ($menuIds !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $menuIds)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $menuIds)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $slugs = array_map(fn ($verb) => $verb . '-' . self::PERMISSION_KEY, self::VERBS);
            $ids = DB::table('admin_permissions')->whereIn('slug', $slugs)->pluck('id');

            DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
            DB::table('admin_permissions')->whereIn('id', $ids)->delete();

            $this->flushAdminPermissionCaches();
        }
    }

    private function seedPermissions(): array
    {
        if (! Schema::hasTable('admin_permissions')) {
            return [];
        }

        $inserted = [];

        foreach (self::VERBS as $verb) {
            $slug = $verb . '-' . self::PERMISSION_KEY;

            if (DB::table('admin_permissions')->where('slug', $slug)->exists()) {
                continue;
            }

            $id = DB::table('admin_permissions')->insertGetId([
                'name'       => ucfirst($verb) . ' ' . str_replace('-', ' ', self::PERMISSION_KEY),
                'slug'       => $slug,
                'category'   => self::CATEGORY,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('permission_types')->updateOrInsert(
                ['permission_id' => $id, 'type' => 'admin'],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $inserted[] = $id;
        }

        return $inserted;
    }

    private function grantToPm(array $permissionIds): void
    {
        if ($permissionIds === [] || ! Schema::hasTable('admin_roles')) {
            return;
        }

        $pmRoleId = DB::table('admin_roles')->where('slug', 'pm')->value('id');

        if (! $pmRoleId) {
            return;
        }

        foreach ($permissionIds as $pid) {
            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $pmRoleId, 'permission_id' => $pid],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    private function seedMenuRows(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $rootId = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', self::SECTION_TITLE)
            ->whereNull('uri')
            ->value('id');

        if (! $rootId) {
            $rootId = DB::table('admin_menu')->insertGetId([
                'parent_id'  => 0,
                'order'      => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1,
                'title'      => self::SECTION_TITLE,
                'icon'       => self::SECTION_ICON,
                'uri'        => null,
                'permission' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $childOrder = (int) DB::table('admin_menu')->where('parent_id', $rootId)->max('order');

        foreach (self::CHILDREN as $uri => [$title, $permission]) {
            if (DB::table('admin_menu')->where('uri', $uri)->exists()) {
                continue;
            }

            DB::table('admin_menu')->insert([
                'parent_id'  => $rootId,
                'order'      => ++$childOrder,
                'title'      => $title,
                'icon'       => '•',
                'uri'        => $uri,
                'permission' => $permission,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function tablesReady(): bool
    {
        foreach (self::GUARDED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    private function flushAdminPermissionCaches(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
