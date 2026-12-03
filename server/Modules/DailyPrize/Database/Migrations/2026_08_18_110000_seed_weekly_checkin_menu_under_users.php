<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-18: bring back the "Weekly Check-in" admin page (the 7-day
 * login-reward dialog the app already ships) and put it in the Users section.
 *
 * The feature is Modules/DailyPrize — fully working: admin pages
 * daily-gift-types (weeks 1-4) -> daily-gifts/{week} (day 1-7 rewards:
 * coins / vip / ware / badge / achievement), routed from
 * Modules/DailyPrize/Routes/web.php, permissions browse-daily-prize /
 * browse-daily-gift already seeded, and the app consumes
 * GET api/current-day + POST api/receive-daily-prize.
 *
 * WHY IT VANISHED: AdminMenuRebuildSeeder (the 2026-08-07 feature-based menu
 * rebuild) truncates admin_menu and reseeds from its static tree(), whose
 * "URIs verified against app/Admin/routes.php" — module-routed pages fell out.
 * Same failure mode the seeder itself documents for ovip ("routed from
 * Modules/Vip/Routes/web.php — that's why the first rebuild missed them").
 * Verified on the live demo: zero admin_menu rows match %daily%.
 *
 * Seeds ONE leaf under the Users section: uri daily-gift-types (the weeks
 * grid is the feature's entry page; each week links into its 7 days), with
 * the exact permission slug its controller enforces, bound to the '*'-holder
 * roles + demo-viewer — mirroring 2026_08_17_100000_seed_regions_countries
 * _menu_section. Staff roles (pm, panel-created) see it automatically through
 * the permission slug via MenuVisibility.
 *
 * Idempotent: skips when a daily-gift-types row already exists. down()
 * removes the leaf + its role bindings.
 */
return new class extends Migration
{
    private const URI        = 'daily-gift-types';
    private const TITLE      = 'Weekly Check-in';
    private const PERMISSION = 'browse-daily-prize';

    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $roleIds = $this->visibleRoleIds();

        $existing = DB::table('admin_menu')->where('uri', self::URI)->first();
        if ($existing) {
            $this->bindRoles($existing->id, $roleIds);
            return;
        }

        $usersSection = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', 'Users')
            ->whereNull('uri')
            ->first();

        if (!$usersSection) {
            return;
        }

        $menuId = DB::table('admin_menu')->insertGetId([
            'parent_id'  => $usersSection->id,
            'order'      => (int) DB::table('admin_menu')->where('parent_id', $usersSection->id)->max('order') + 1,
            'title'      => self::TITLE,
            'icon'       => '•',
            'uri'        => self::URI,
            'permission' => self::PERMISSION,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->bindRoles($menuId, $roleIds);
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $ids = DB::table('admin_menu')->where('uri', self::URI)->pluck('id')->all();

        if (empty($ids)) {
            return;
        }

        if (Schema::hasTable('admin_role_menu')) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
        }

        DB::table('admin_menu')->whereIn('id', $ids)->delete();
    }

    /**
     * Super-admin roles (holders of '*', resolved dynamically) plus the demo
     * view-only role — the same audience every recent menu migration targets.
     */
    private function visibleRoleIds(): array
    {
        $ids = [];

        if (Schema::hasTable('admin_role_permissions') && Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_role_permissions as rp')
                ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('p.slug', '*')
                ->pluck('rp.role_id')
                ->all();
        }

        if (empty($ids) && Schema::hasTable('admin_roles')) {
            $ids = DB::table('admin_roles')
                ->whereIn('slug', ['developer', 'admin', 'administrator'])
                ->pluck('id')
                ->all();
        }

        if (Schema::hasTable('admin_roles')) {
            $demo = DB::table('admin_roles')->where('slug', 'demo-viewer')->value('id');
            if ($demo) {
                $ids[] = $demo;
            }
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function bindRoles(int $menuId, array $roleIds): void
    {
        if (empty($roleIds) || !Schema::hasTable('admin_role_menu')) {
            return;
        }

        foreach ($roleIds as $roleId) {
            $exists = DB::table('admin_role_menu')
                ->where('role_id', $roleId)
                ->where('menu_id', $menuId)
                ->exists();

            if (!$exists) {
                DB::table('admin_role_menu')->insert([
                    'role_id'    => $roleId,
                    'menu_id'    => $menuId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
