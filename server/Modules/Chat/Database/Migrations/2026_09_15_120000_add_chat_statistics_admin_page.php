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

    private const SLUG = 'browse-chat-stats';

    private const URI = 'chat-statistics';

    private const TITLE = 'Chat Statistics';

    private const SECTION_TITLE = 'Chat & Groups';

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $permissionId = $this->seedPermission();
        $this->grantToPm($permissionId);
        $this->seedMenuRow();

        if ($permissionId !== null) {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
        }
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        if (Schema::hasTable('admin_menu')) {
            $menuId = DB::table('admin_menu')->where('uri', self::URI)->value('id');

            if ($menuId) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->where('menu_id', $menuId)->delete();
                }
                DB::table('admin_menu')->where('id', $menuId)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $id = DB::table('admin_permissions')->where('slug', self::SLUG)->value('id');

            if ($id) {
                DB::table('admin_role_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_types')->where('permission_id', $id)->delete();
                DB::table('admin_permissions')->where('id', $id)->delete();
            }

            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
        }
    }

    private function seedPermission(): ?int
    {
        if (! Schema::hasTable('admin_permissions')) {
            return null;
        }

        if (DB::table('admin_permissions')->where('slug', self::SLUG)->exists()) {
            return null;
        }

        $id = DB::table('admin_permissions')->insertGetId([
            'name'       => 'Browse chat stats',
            'slug'       => self::SLUG,
            'category'   => self::CATEGORY,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permission_types')->updateOrInsert(
            ['permission_id' => $id, 'type' => 'admin'],
            ['created_at' => now(), 'updated_at' => now()]
        );

        return $id;
    }

    private function grantToPm(?int $permissionId): void
    {
        if ($permissionId === null || ! Schema::hasTable('admin_roles')) {
            return;
        }

        $pmRoleId = DB::table('admin_roles')->where('slug', 'pm')->value('id');

        if (! $pmRoleId) {
            return;
        }

        DB::table('admin_role_permissions')->updateOrInsert(
            ['role_id' => $pmRoleId, 'permission_id' => $permissionId],
            ['created_at' => now(), 'updated_at' => now()]
        );
    }

    private function seedMenuRow(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        if (DB::table('admin_menu')->where('uri', self::URI)->exists()) {
            return;
        }

        $rootId = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', self::SECTION_TITLE)
            ->whereNull('uri')
            ->value('id');

        if (! $rootId) {
            return;
        }

        DB::table('admin_menu')->insert([
            'parent_id'  => $rootId,
            'order'      => (int) DB::table('admin_menu')->where('parent_id', $rootId)->max('order') + 1,
            'title'      => self::TITLE,
            'icon'       => '•',
            'uri'        => self::URI,
            'permission' => self::SLUG,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
};
