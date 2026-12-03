<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The daily check-in is a feature of its own and its panel page lives under its own "Daily Prize" section. The older migrations planted the page
 * under the Users section, and a server that ran them still shows it there. This moves exactly that row (same row, same id, same permission,
 * same role bindings) into the feature's section, and gives the section to the roles that could already see the page. It touches no row of
 * another feature and no permission. Safe to run any number of times; a server with no such row is left alone.
 */
return new class extends Migration
{
    private const SLUG = 'daily_prize';

    private const SECTION = 'Daily Prize';

    private const LEAF = 'daily-gift-types';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $leaf = DB::table('admin_menu')->where('uri', self::LEAF)->first();
        if ($leaf === null) {
            return;
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::SECTION)->whereNull('uri')->value('id');
        if (! $section) {
            $section = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0,
                'order' => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1,
                'title' => self::SECTION,
                'icon' => 'fa-gift',
                'uri' => null,
                'permission' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->updateOrInsert(
                ['feature_slug' => self::SLUG, 'kind' => 'menu', 'ref_key' => 'section:' . self::SECTION],
                ['ref_id' => $section, 'created_at' => now()],
            );
        }

        if ((int) $leaf->parent_id !== (int) $section) {
            DB::table('admin_menu')->where('id', $leaf->id)->update([
                'parent_id' => $section,
                'order' => (int) DB::table('admin_menu')->where('parent_id', $section)->max('order') + 1,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('admin_role_menu')) {
            foreach (DB::table('admin_role_menu')->where('menu_id', $leaf->id)->distinct()->pluck('role_id') as $roleId) {
                if (! DB::table('admin_role_menu')->where('role_id', $roleId)->where('menu_id', $section)->exists()) {
                    DB::table('admin_role_menu')->insert(['role_id' => $roleId, 'menu_id' => $section, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        // nothing to undo: the rows stay where the feature keeps them
    }
};
