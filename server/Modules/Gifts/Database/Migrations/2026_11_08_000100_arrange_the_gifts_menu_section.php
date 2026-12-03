<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A server whose Gift Settings or lucky reports page was planted at the top level of the sidebar (an old migration did that when the page it
 * sits next to was not there) gets the page inside the Gifts section, and the section in its order. Only parent_id and order move.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->arrange();
    }

    public function down(): void
    {
        // an order and a parent are not worth putting back: nothing reads the old shape
    }

    // The layout rule of the Gifts section (the same rule the gifts:arrange-menu command runs), written out here so this migration
    // does not depend on application code.
    private const SECTION = 'Gifts';

    /** the pages in their order; the ones the section holds beyond these keep their place between the lucky pages and the settings */
    private const ORDER = ['gifts', 'gift-categories', 'gift-summary', 'lucky-gift-reports', 'lucky-gift-settings', 'gift-settings'];

    /** the pages that sit last, in this order */
    private const LAST = ['lucky-gift-settings', 'gift-settings'];

    private function arrange(): int
    {
        if (! Schema::hasTable('admin_menu')) {
            return 0;
        }

        $hasArranged = Schema::hasColumn('admin_menu', 'arranged');
        $leaves = DB::table('admin_menu')->whereIn('uri', self::ORDER)->get()->keyBy('uri');
        if ($leaves->isEmpty()) {
            return 0;
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::SECTION)->where(fn ($q) => $q->whereNull('uri')->orWhere('uri', ''))->orderBy('id')->first();
        $changed = 0;

        if ($section === null) {
            // only a stray leaf is there (a server whose section was never planted): the section is made where the first stray stands
            $first = $leaves->sortBy('order')->first();
            $sectionId = (int) DB::table('admin_menu')->insertGetId([
                'parent_id' => 0, 'order' => (int) $first->order, 'title' => self::SECTION, 'icon' => 'fa-gift', 'uri' => null,
                'permission' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $changed++;
        } else {
            $sectionId = (int) $section->id;
            if ($hasArranged && (int) ($section->arranged ?? 0) === 1) {
                return 0;
            }
        }

        foreach ($leaves as $leaf) {
            if ((int) $leaf->parent_id === 0 && (int) $leaf->id !== $sectionId) {
                DB::table('admin_menu')->where('id', $leaf->id)->update(['parent_id' => $sectionId, 'updated_at' => now()]);
                $changed++;
            }
        }

        $children = DB::table('admin_menu')->where('parent_id', $sectionId)->orderBy('order')->orderBy('id')->get();
        if ($hasArranged && $children->contains(fn ($c) => (int) ($c->arranged ?? 0) === 1)) {
            return $changed;
        }

        $byUri = $children->keyBy('uri');
        $head = array_values(array_filter(self::ORDER, fn ($u) => ! in_array($u, self::LAST, true) && $u !== 'lucky-gift-reports'));
        $sequence = [];
        foreach ($head as $uri) {
            if ($byUri->has($uri)) {
                $sequence[] = $byUri[$uri];
            }
        }
        if ($byUri->has('lucky-gift-reports')) {
            $sequence[] = $byUri['lucky-gift-reports'];
        }
        $known = array_merge($head, ['lucky-gift-reports'], self::LAST);
        foreach ($children as $child) {
            if (! in_array((string) $child->uri, $known, true)) {
                $sequence[] = $child;
            }
        }
        foreach (self::LAST as $uri) {
            if ($byUri->has($uri)) {
                $sequence[] = $byUri[$uri];
            }
        }

        foreach ($sequence as $i => $row) {
            if ((int) $row->order !== $i + 1) {
                DB::table('admin_menu')->where('id', $row->id)->update(['order' => $i + 1, 'updated_at' => now()]);
                $changed++;
            }
        }

        return $changed;
    }
};
