<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-09-04: every gift-related setting scattered across Timing
 * Settings (combo durations), Work Settings (platform_share), Room Boom
 * Settings (cycle cooldown / countdown), and the standalone "Lucky Gift
 * Settings" page is now on one page — "Gift Settings" (admin/gift-settings,
 * SettingController::giftSettings) — inside the Gifts menu section.
 *
 * This migration only touches the sidebar: it removes the standalone "Lucky
 * Gift Settings" leaf (its content is merged into the new page) and adds
 * "Gift Settings" in its place, same parent/order/permission — no admin who
 * could see the old leaf loses access, and no key, table, route, or
 * controller is touched (GiftController::luckyGiftSettings + its route stay
 * intact, just unlinked from the menu; FairLuckSettingsController is
 * untouched). The Timing / Work / Room Boom pages keep their own leaves —
 * only the moved fields left them.
 */
return new class extends Migration
{
    private const OLD_URI = 'lucky-gift-settings';
    private const NEW_URI = 'gift-settings';

    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $old = DB::table('admin_menu')->where('uri', self::OLD_URI)->first();

        if (DB::table('admin_menu')->where('uri', self::NEW_URI)->exists()) {
            return;
        }

        $parentId   = $old->parent_id ?? 0;
        $order      = $old->order ?? ((int) DB::table('admin_menu')->max('order') + 1);
        $permission = $old->permission ?? null;

        $menuId = DB::table('admin_menu')->insertGetId([
            'parent_id'  => $parentId,
            'order'      => $order,
            'title'      => 'Gift Settings',
            'icon'       => 'fa-sliders',
            'uri'        => self::NEW_URI,
            'permission' => $permission,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($old && Schema::hasTable('admin_role_menu')) {
            $roleIds = DB::table('admin_role_menu')->where('menu_id', $old->id)->pluck('role_id');

            foreach ($roleIds as $roleId) {
                DB::table('admin_role_menu')->insert([
                    'role_id'    => $roleId,
                    'menu_id'    => $menuId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if ($old) {
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->where('menu_id', $old->id)->delete();
            }
            DB::table('admin_menu')->where('id', $old->id)->delete();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $new = DB::table('admin_menu')->where('uri', self::NEW_URI)->first();

        if ($new && !DB::table('admin_menu')->where('uri', self::OLD_URI)->exists()) {
            DB::table('admin_menu')->where('id', $new->id)->update([
                'title'      => 'Lucky Gift Settings',
                'uri'        => self::OLD_URI,
                'updated_at' => now(),
            ]);
        }
    }
};
