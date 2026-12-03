<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The moments feature no longer has a viewer screen or a settings page (the list page shows one moment with its comments, likes and gifts).
 * On a server that has the old rows:
 *  - the menu row `moment-viewer` points at a route that is gone: that one menu row is removed, with its role links and its record as the feature's own.
 *  - the two settings permissions (`browse-moment-settings`, `edit-moment-settings`) stop being the feature's (their record in feature_panel_rows goes);
 *    the permissions themselves stay in admin_permissions and the roles keep them.
 * No moment, comment, like, gift, setting value (`configs.upload_moment`) or role is touched. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'moments';

    public function up(): void
    {
        if (Schema::hasTable('admin_menu')) {
            $ids = DB::table('admin_menu')->where('uri', 'moment-viewer')->pluck('id')->all();
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }

        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('kind', 'menu')->where('ref_key', 'moment-viewer')->delete();
        DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->where('kind', 'permission')
            ->whereIn('ref_key', ['browse-moment-settings', 'edit-moment-settings'])->delete();
    }

    public function down(): void
    {
        // nothing to undo: a menu row of a route that is gone and a record are not data to bring back
    }
};
