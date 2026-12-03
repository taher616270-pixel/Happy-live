<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "Daily Prize" section of the daily check-in belongs right after the Users section in the panel menu, and the sections the first move
 * migration planted at the end of the menu are put there on a server that already ran it (a fresh install plants it after the anchor). The
 * section takes the place right behind the Users section and the sections that were below it move down by one; nothing else changes (no row is
 * created, deleted or reparented, no permission or role binding is touched). Safe to run any number of times: a section that already stands
 * there moves nothing.
 */
return new class extends Migration
{
    private const SECTION = 'Daily Prize';

    /** the top-level sections it goes behind, the first one that exists */
    private const AFTER = ['Users'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $top = fn () => DB::table('admin_menu')->where('parent_id', 0)->whereNull('uri');
        $section = $top()->where('title', self::SECTION)->first();
        if ($section === null) {
            return;
        }
        $anchor = null;
        foreach (self::AFTER as $title) {
            if ($anchor = $top()->where('title', $title)->first()) {
                break;
            }
        }
        if ($anchor === null) {
            return;
        }

        $next = DB::table('admin_menu')->where('parent_id', 0)->where('id', '!=', $section->id)
            ->where('order', '>', $anchor->order)->orderBy('order')->orderBy('id')->first();
        if ((int) $section->order > (int) $anchor->order && ($next === null || (int) $section->order < (int) $next->order)) {
            return; // already between the anchor and the next one
        }

        DB::table('admin_menu')->where('parent_id', 0)->where('id', '!=', $section->id)->where('order', '>', $anchor->order)->increment('order');
        DB::table('admin_menu')->where('id', $section->id)->update(['order' => (int) $anchor->order + 1, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // nothing to undo: the section stays where the feature keeps it
    }
};
