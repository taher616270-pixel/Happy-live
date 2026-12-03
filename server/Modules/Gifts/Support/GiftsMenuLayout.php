<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shape of the Gifts section of the sidebar: ONE section, whose pages come in this order and whose settings page is the last one.
 *
 *   Gifts - Gift Categories - Gift Summary - Gift Banner Ranges - Lucky Gift Reports - Lucky Gift Settings - Gift Settings
 *
 * Why this exists: two old migrations (2026_06_12_140001 for the lucky reports, 2026_09_04_180000 for Gift Settings) planted their page next to
 * a page that is not there on a server where the feature was installed alone, so the row landed at the TOP level of the sidebar
 * (parent_id 0) and the installer, which never touches a row whose uri exists, left it there. This puts such a row inside the section
 * and orders the section. It is idempotent, writes only `parent_id` and `order`, and leaves a section alone once an admin arranged it
 * in Menu Order (admin_menu.arranged).
 */
final class GiftsMenuLayout
{
    public const SECTION = 'Gifts';

    /** the pages in their order; the ones the section holds beyond these keep their place between the lucky pages and the settings */
    public const ORDER = ['gifts', 'gift-categories', 'gift-summary', 'gift-banner-ranges', 'lucky-gift-reports', 'lucky-gift-settings', 'gift-settings'];

    /** the pages that sit last, in this order */
    private const LAST = ['lucky-gift-settings', 'gift-settings'];

    /** @return int how many rows changed (moved into the section or given another order) */
    public static function arrange(): int
    {
        if (! Schema::hasTable('admin_menu')) {
            return 0;
        }

        $hasArranged = SchemaProbe::hasColumn('admin_menu', 'arranged');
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
}
