<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sidebar row and the gates for the Unit Target Policy page
 * - App\Admin\Controllers\
 * UnitTargetPolicyController, GET admin/unit-target - as the last row of the
 * existing Agencies section, under Targets.
 *
 * THREE VERBS, NOT FIVE. The page lists policy versions (browse), saves a new
 * one (create) and flips the app-wide switch (edit). There is no edit of a
 * version and no delete of one - UnitTargetPolicy refuses both - and no show
 * page, so `edit-unit-target` gates the switch and `delete-`/`show-` would be
 * gates over nothing. A slug with no route behind it is noise; a route with no
 * slug behind it is an open door.
 *
 * THE GATES ARE NOT THE AUTHORISATION. Only platform admins may read or change
 * this screen - the controller requires isPlatformAdmin()
 * on every action. The slugs exist so the sidebar row can be rendered and so
 * EnforceResourcePermission has something to check.
 *
 * Companion changes that MUST land in the same deploy (the four-file rule):
 * PermissionTypeSeeder, AdminMenuRebuildSeeder (URI_PERMISSION + the Agencies
 * section of tree()), deploy/admin-menu.manifest and
 * resources/admin/menu-order.manifest - the last two regenerated with
 * `php artisan appgo:menu-manifest --write`, never hand-edited.
 *
 * Idempotent: every insert is existence-checked. down() removes exactly what
 * up() adds and leaves the section alone.
 */
return new class extends Migration
{
    /**
     * Every table up() and down() touch, checked as ONE set: what this
     * migration cannot finish in full it must not start.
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
    ];

    private const CATEGORY = 'Host Agencies';

    private const PERMISSION_KEY = 'unit-target';

    private const VERBS = ['browse', 'create', 'edit'];

    private const SECTION_TITLE = 'Agencies';

    private const URI = 'unit-target';

    private const TITLE = 'Unit Target';

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $ids = $this->seedPermissions();
        $this->grantToPm($ids);
        $this->seedMenuRow();

        if ($ids !== []) {
            // Admin::flushAllCachedPermissions() inlined: --migrate-first ships
            // migrations BEFORE the code, so a migration that calls into app/
            // runs against whatever is still in the container.
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
        }
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $menuId = DB::table('admin_menu')->where('uri', self::URI)->value('id');

        if ($menuId) {
            DB::table('admin_role_menu')->where('menu_id', $menuId)->delete();
            DB::table('admin_menu')->where('id', $menuId)->delete();
        }

        foreach (self::VERBS as $verb) {
            $id = DB::table('admin_permissions')->where('slug', $verb . '-' . self::PERMISSION_KEY)->value('id');

            if ($id) {
                DB::table('admin_role_permissions')->where('permission_id', $id)->delete();
                DB::table('permission_types')->where('permission_id', $id)->delete();
                DB::table('admin_permissions')->where('id', $id)->delete();
            }
        }

        Cache::add('admin_perm_cache_version', 1);
        Cache::increment('admin_perm_cache_version');
    }

    /** @return int[] ids of rows this migration actually inserted */
    private function seedPermissions(): array
    {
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

            // Without this row the slug exists but is invisible to the role
            // editor, which is how a gate ends up granted to nobody.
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
        if ($permissionIds === []) {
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
     * permission is set at INSERT time so MenuVisibility grants any role holding
     * browse-unit-target sidebar access with no admin_role_menu binding pass.
     */
    private function seedMenuRow(): void
    {
        if (DB::table('admin_menu')->where('uri', self::URI)->exists()) {
            return;
        }

        $rootId = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', self::SECTION_TITLE)
            ->whereNull('uri')
            ->value('id');

        // Every rebuilt menu has an Agencies section. Without one this install's
        // sidebar is not the one tree() builds, and a second root here would be
        // a stray section; AdminMenuRebuildSeeder adds the row once it exists.
        if (! $rootId) {
            return;
        }

        DB::table('admin_menu')->insert([
            'parent_id'  => $rootId,
            'order'      => (int) DB::table('admin_menu')->where('parent_id', $rootId)->max('order') + 1,
            'title'      => self::TITLE,
            'icon'       => '•',
            'uri'        => self::URI,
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
};
