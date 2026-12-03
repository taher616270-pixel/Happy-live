<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The levels no longer show the CP or the rooms (owner 2026-11-05). On a server that has old rows of them:
 *  - the menu row `vips-cp` points at a route that is gone: that one menu row is removed (and its record as the feature's own).
 *    No data is touched: not a level, not a reward, not a setting, not a role.
 *  - the permission of the winners page was named after the rooms (`browse-room-level-history`); the page lists the winners of every
 *    level reward, so it is `browse-level-rewards-history` now. The row keeps its id (the roles that hold it keep it), only the slug
 *    changes, and only when the new slug is free.
 *  - the five `*-room-vip` permissions were declared here and belong to the rooms: the feature stops owning them (their record in
 *    feature_panel_rows goes); the permissions themselves stay in admin_permissions, the roles keep them.
 * Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'levels';

    public function up(): void
    {
        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')->where('uri', 'vips-cp')->pluck('id')->all();
            if ($ids !== []) {
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('admin_permissions')) {
            $old = DB::table('admin_permissions')->where('slug', 'browse-room-level-history')->first(['id']);
            $new = DB::table('admin_permissions')->where('slug', 'browse-level-rewards-history')->first(['id']);
            if ($old !== null && $new === null) {
                DB::table('admin_permissions')->where('id', $old->id)->update(['slug' => 'browse-level-rewards-history']);
            }
        }

        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('kind', 'menu')->where('ref_key', 'vips-cp')->delete();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('kind', 'permission')
            ->whereIn('ref_key', ['browse-room-vip', 'create-room-vip', 'delete-room-vip', 'edit-room-vip', 'show-room-vip'])->delete();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('kind', 'permission')
            ->where('ref_key', 'browse-room-level-history')->delete();

        if (Schema::hasTable('admin_permissions')) {
            $row = DB::table('admin_permissions')->where('slug', 'browse-level-rewards-history')->first(['id']);
            if ($row !== null) {
                DB::table('feature_panel_rows')->updateOrInsert(
                    ['feature_slug' => self::SLUG, 'kind' => 'permission', 'ref_key' => 'browse-level-rewards-history'],
                    ['ref_id' => (int) $row->id, 'created_at' => now()],
                );
            }
        }
    }

    public function down(): void
    {
        // nothing to undo: a removed menu row for a route that is gone and a renamed slug are not data to bring back
    }
};
