<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The menu row of this feature's page(s) was planted without a permission by the base migration 2026_08_29_050000 (a parking-lot entry
 * for pages that had a route and no menu row). The feature now plants the row itself (slots.panel_menu, with its permission); on a server
 * that already has the row, this gives it the permission it was missing and records it as the feature's own (so switching the module off
 * hides it). A row that is not there is skipped, a row that already has a permission is never changed. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'tribe_reward';

    /** uri => permission slug */
    private const LEAVES = ['tribe_periods' => 'browse-tribe-periods'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || ! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        foreach (self::LEAVES as $uri => $permission) {
            DB::table('admin_menu')->where('uri', $uri)->whereNull('permission')->update(['permission' => $permission, 'updated_at' => now()]);
            DB::table('admin_menu')->where('uri', $uri)->where('permission', '')->update(['permission' => $permission, 'updated_at' => now()]);

            $leaf = DB::table('admin_menu')->where('uri', $uri)->orderBy('id')->first(['id']);
            if ($leaf) {
                DB::table('feature_panel_rows')->updateOrInsert(
                    ['feature_slug' => self::SLUG, 'kind' => 'menu', 'ref_key' => $uri],
                    ['ref_id' => (int) $leaf->id, 'created_at' => now()],
                );
            }
        }
    }

    public function down(): void
    {
        // a data repair: nothing to undo
    }
};
