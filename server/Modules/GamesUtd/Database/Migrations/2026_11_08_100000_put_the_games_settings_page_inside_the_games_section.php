<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026_06_15_100001 plants the settings page (games-access-settings) under the parent of its sibling, "all-games". On a server where that
 * sibling is not there (a clean install: the feature plants its own menu only after its migrations ran) the page was planted at the TOP of the
 * menu, alone, outside the Games section and without a record, so the switch could not hide it either.
 *
 * This puts such a page inside the Games section (the section is created here when it is not there yet, the way the feature's own menu does)
 * and records both rows as the feature's own. It moves one row and writes records; nothing is deleted. A page that already sits inside a
 * section is left alone. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'games';

    private const URI = 'games-access-settings';

    private const SECTION = 'Games';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || ! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        $leaf = DB::table('admin_menu')->where('uri', self::URI)->first(['id', 'parent_id', 'title']);
        if ($leaf === null) {
            return;
        }

        // the page is the games' visibility conditions; "Games Settings" is the page of the general numbers (uri game-settings)
        if (in_array($leaf->title, ['Games Settings', 'Game Conditions', 'Game Visibility Conditions'], true)) {
            DB::table('admin_menu')->where('id', $leaf->id)->update(['title' => 'Visibility Rules', 'updated_at' => now()]);
        }
        // the row that 2026_06_15_100001 planted wears a section's gamepad and the games catalogue's permission, or none (no sibling to copy from): a leaf of this section wears the bullet of the others and its own permission
        $own = DB::table('admin_menu')->where('id', $leaf->id)->first(['icon', 'permission']);
        if ($own !== null && ($own->icon === 'fa-gamepad' || $own->permission === null || $own->permission === '' || $own->permission === 'browse-games')) {
            DB::table('admin_menu')->where('id', $leaf->id)->update(['icon' => '•', 'permission' => 'browse-games-access-settings', 'updated_at' => now()]);
        }
        if ((int) $leaf->parent_id !== 0) {
            return;
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::SECTION)->whereNull('uri')->first(['id']);
        $sectionId = $section !== null ? (int) $section->id : $this->plantSection();

        DB::table('admin_menu')->where('id', $leaf->id)->update([
            'parent_id' => $sectionId,
            'order' => (int) DB::table('admin_menu')->where('parent_id', $sectionId)->max('order') + 1,
            'updated_at' => now(),
        ]);

        $this->record('section:' . self::SECTION, $sectionId);
        $this->record(self::URI, (int) $leaf->id);
    }

    public function down(): void
    {
        // nothing to undo: the page was in the wrong place and a record is not data
    }

    private function plantSection(): int
    {
        $order = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1;
        $anchor = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Families')->first(['order']);
        if ($anchor !== null) {
            $order = (int) $anchor->order + 1;
            DB::table('admin_menu')->where('parent_id', 0)->where('order', '>=', $order)->increment('order');
        }

        return (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => 0,
            'order' => $order,
            'title' => self::SECTION,
            'icon' => 'fa-gamepad',
            'uri' => null,
            'permission' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function record(string $key, int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(
            ['feature_slug' => self::SLUG, 'kind' => 'menu', 'ref_key' => $key],
            ['ref_id' => $id, 'created_at' => now()],
        );
    }
};
