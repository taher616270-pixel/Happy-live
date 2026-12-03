<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The check-in has one page, so its panel menu row stands on its own and the section around it is gone (feature.json plants it so on a new
 * install). A server that has the page inside the "Daily Prize" section gets the same row (same id, same permission, same role bindings, the
 * section's place and icon) at the top level, and only then the section row, its role bindings and its record are removed.
 *
 * It touches nothing it cannot be sure is the feature's own and untouched: the page must still sit inside a top-level section called "Daily Prize"
 * that holds nothing else, and must still be called "Weekly Check-in". A page an admin renamed or moved, or a section that holds another page,
 * is left exactly as it is. Safe to run any number of times.
 */
return new class extends Migration
{
    private const URI = 'daily-gift-types';

    private const SECTION = 'Daily Prize';

    private const TITLE = 'Weekly Check-in';

    private const PERMISSION = 'browse-daily-prize';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $leaf = DB::table('admin_menu')->where('uri', self::URI)->first();
        if ($leaf === null || $leaf->title !== self::TITLE) {
            return;
        }
        if ((int) $leaf->parent_id === 0) {
            $this->givePermission($leaf);

            return;
        }
        $section = DB::table('admin_menu')->where('id', $leaf->parent_id)->where('parent_id', 0)->where('title', self::SECTION)->whereNull('uri')->first();
        if ($section === null || DB::table('admin_menu')->where('parent_id', $section->id)->where('id', '!=', $leaf->id)->exists()) {
            return;
        }

        DB::transaction(function () use ($leaf, $section): void {
            DB::table('admin_menu')->where('id', $leaf->id)->update([
                'parent_id' => 0,
                'order' => $section->order,
                'icon' => in_array((string) $leaf->icon, ['', '•'], true) ? $section->icon : $leaf->icon,
                'updated_at' => now(),
            ]);
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->where('menu_id', $section->id)->delete();
            }
            if (Schema::hasTable('feature_panel_rows')) {
                DB::table('feature_panel_rows')->where(['feature_slug' => 'daily_prize', 'kind' => 'menu', 'ref_key' => 'section:' . self::SECTION])->delete();
            }
            DB::table('admin_menu')->where('id', $section->id)->delete();
        });

        $this->givePermission(DB::table('admin_menu')->where('id', $leaf->id)->first());
    }

    /** a direct item planted by an install carries no permission (the applier plants none): it gets the page's own, only while it has none */
    private function givePermission(object $leaf): void
    {
        if ($leaf->permission !== null && $leaf->permission !== '') {
            return;
        }
        DB::table('admin_menu')->where('id', $leaf->id)->update(['permission' => self::PERMISSION, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // nothing to undo: the page stays a direct item
    }
};
