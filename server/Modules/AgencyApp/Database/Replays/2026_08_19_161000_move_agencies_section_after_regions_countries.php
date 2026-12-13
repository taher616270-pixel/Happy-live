<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "Agencies" root section (id 27 on a reference install) moves to
 * sit DIRECTLY under "Regions & Countries" (id 222) in the sidebar.
 *
 * Root orders before this migration (2026-08-19 snapshot):
 *   Dashboard=1, Regions & Countries=2, Users=3, VIP=4, CP=5, Events=6,
 *   Levels=7, Agencies=8, Rooms & Live=9, Gifts=10, Store=11, then the tail
 *   sections at 108+ with several DUPLICATE orders (Rewards/Badges both 113,
 *   Moderation/Emojis both 115, Ads/Room Boom/Room Cup all 116, ...).
 *
 * Because of those duplicates, absolute-number arithmetic is fragile — so
 * instead the migration re-derives the full root sequence ordered by
 * (`order`, id) — exactly how the sidebar renders ties today — pulls
 * Agencies out, re-inserts it right after Regions & Countries, and
 * renumbers roots sequentially 1..N. Relative order of every other section
 * is preserved verbatim; only rows whose `order` actually changes are
 * written. Children are untouched (encore orders siblings per parent, so
 * root renumbering cannot collide with leaf orders).
 *
 * Idempotent: a re-run derives the same sequence and writes nothing.
 * Sections are matched by title + uri NULL (the stable convention used by
 * the 08-15/08-19 menu migrations), with a reference install ids as fallback.
 */
return new class extends Migration
{
    private const AGENCIES_ID = 27;
    private const REGIONS_ID  = 222;

    public function up(): void
    {
        $this->repositionAfter('Regions & Countries', self::REGIONS_ID);
    }

    public function down(): void
    {
        // Pre-migration neighbour: Agencies sat right after Levels.
        $this->repositionAfter('Levels', null);
    }

    private function repositionAfter(string $anchorTitle, ?int $anchorFallbackId): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $agencies = $this->rootSection('Agencies', self::AGENCIES_ID);
        $anchor   = $this->rootSection($anchorTitle, $anchorFallbackId);
        if ($agencies === null || $anchor === null || $agencies->id === $anchor->id) {
            return;
        }

        $roots = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $sequence = [];
        foreach ($roots as $row) {
            if ($row->id === $agencies->id) {
                continue;
            }
            $sequence[] = $row;
            if ($row->id === $anchor->id) {
                $sequence[] = $agencies;
            }
        }

        foreach ($sequence as $index => $row) {
            $order = $index + 1;
            if ((int) $row->order !== $order) {
                DB::table('admin_menu')->where('id', $row->id)->update([
                    'order'      => $order,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function rootSection(string $title, ?int $fallbackId): ?object
    {
        $row = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->whereNull('uri')
            ->where('title', $title)
            ->orderBy('id')
            ->first();

        if ($row === null && $fallbackId !== null) {
            $row = DB::table('admin_menu')
                ->where('parent_id', 0)
                ->where('id', $fallbackId)
                ->first();
        }

        return $row;
    }
};