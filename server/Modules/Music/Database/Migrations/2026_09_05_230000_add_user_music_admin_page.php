<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-09-05: music is uploaded straight from the app
 * (POST /api/v1/music/create, any authenticated user, `url` validated as
 * 'required' and nothing more) and MusicController@index hands the whole
 * `music` table to every client. There was NO admin page anywhere in the
 * panel: nobody could see what had been uploaded, by whom, or take it down.
 *
 * Ships the moderation page's gate + sidebar row for installs that already
 * exist. A fresh install gets both from PermissionTypeSeeder and
 * AdminMenuRebuildSeeder::musicSection(), which carry the same set — the
 * four-file rule: migration + seeder + deploy/admin-menu.manifest +
 * resources/admin/menu-order.manifest.
 *
 * Only the two verbs UserMusicController actually enforces are seeded
 * (browse/delete). It has no create/edit/show route, so a row for those would
 * advertise a grant that gates nothing.
 *
 * Idempotent: every insert is existence-checked. down() removes exactly what
 * up() adds.
 */
return new class extends Migration
{
    /**
     * Every table up() and down() touch, checked as ONE set.
     *
     * A guard over part of the write set is the bug it looks like a fix for:
     * 2026_08_16_130000 checked admin_permissions, wrote permission_types too,
     * and died half-applied where the second table was absent -- the gate row
     * landed, its type row did not (measured 2026-09-15). What this migration
     * cannot finish in full it must not start. A no-op wherever all of these
     * exist, which is every production database.
     *
     * @var string[]
     */
    private const GUARDED_TABLES = [
        'admin_permissions',
        'permission_types',
        'admin_role_permissions',
        'admin_roles',
        'admin_menu',
        'admin_role_menu',
        'role_categories',
    ];

    private const CATEGORY = 'Music';

    private const CATEGORY_SORT = 53;

    private const PERMISSION_KEY = 'user-music';

    private const VERBS = ['browse', 'delete'];

    private const SECTION_TITLE = 'Music';

    private const SECTION_ICON = 'fa-music';

    private const MENU_URI = 'user-music';

    private const MENU_TITLE = 'User Music';

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $this->seedCategory();
        $ids = $this->seedPermissions();
        $this->grantToPm($ids);
        $this->seedMenuRow();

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
            $childIds = DB::table('admin_menu')->where('uri', self::MENU_URI)->pluck('id')->all();

            $rootId = DB::table('admin_menu')
                ->where('parent_id', 0)
                ->where('title', self::SECTION_TITLE)
                ->whereNull('uri')
                ->value('id');

            $menuIds = $rootId ? array_merge($childIds, [$rootId]) : $childIds;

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

        if (Schema::hasTable('role_categories')) {
            DB::table('role_categories')->where('slug', self::CATEGORY)->delete();
        }
    }

    /**
     * The role screen groups grants by role_categories; without the row the two
     * permissions below render with no heading to find them under.
     */
    private function seedCategory(): void
    {
        if (! Schema::hasTable('role_categories')) {
            return;
        }

        DB::table('role_categories')->updateOrInsert(
            ['slug' => self::CATEGORY, 'type' => 'admin'],
            [
                'name_en'    => self::CATEGORY,
                'sort'       => self::CATEGORY_SORT,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    /** @return int[] ids of rows this migration actually inserted */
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
                // Same display-name convention as PermissionTypeSeeder.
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

    /**
     * Its own root section, matching how every other single-feature surface
     * here (Badges, Room Boom, Lucky Box, Reels, Moments) is presented.
     * permission is set at INSERT time so MenuVisibility grants any role
     * holding browse-user-music sidebar access with no admin_role_menu pass.
     */
    private function seedMenuRow(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        if (DB::table('admin_menu')->where('uri', self::MENU_URI)->exists()) {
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

        DB::table('admin_menu')->insert([
            'parent_id'  => $rootId,
            'order'      => (int) DB::table('admin_menu')->where('parent_id', $rootId)->max('order') + 1,
            'title'      => self::MENU_TITLE,
            'icon'       => '•',
            'uri'        => self::MENU_URI,
            'permission' => 'browse-' . self::PERMISSION_KEY,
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

    /**
     * #208/#56: inlined from App\Traits\AdminTraits\HasPermissions::
     * flushAllCachedPermissions() so this migration has no App\ dependency —
     * deploy-client.sh's --migrate-first ships migrations before the code
     * that defines that trait arrives. Same three cache operations, same
     * afterCommit timing (a request reading between the flush and the
     * commit would otherwise re-cache the old set for the full TTL).
     */
    private function flushAdminPermissionCaches(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
