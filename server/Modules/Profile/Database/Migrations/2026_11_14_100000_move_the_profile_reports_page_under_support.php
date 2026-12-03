<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner (2026-11-14): the profile reports page belongs to the Support section of the sidebar. A server that already drew the page under
 * "Profile" keeps that row (the panel-slot applier never re-places a row that exists), so this moves it. up(): when the page row exists, the
 * Support section exists and the owner did not arrange the row by hand (arranged = 1), the row is re-parented under Support, ahead of that
 * section's settings pages (the settings page stays last), and the "Profile" section is removed if it is left with no child. The page's
 * uri, permission and role bindings are not touched. Without a Support section nothing moves: the page stays where it is. Running it again
 * changes nothing. down(): nothing, the row is only drawn elsewhere.
 */
return new class extends Migration
{
    private const URI = 'profile/reports';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }
        $row = DB::table('admin_menu')->where('uri', self::URI)->first();
        $support = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->whereNull('uri')->first();
        if (! $row || ! $support || (int) $row->parent_id === (int) $support->id) {
            return;
        }
        if (Schema::hasColumn('admin_menu', 'arranged') && (int) ($row->arranged ?? 0) === 1) {
            return;
        }

        DB::transaction(function () use ($row, $support): void {
            $kids = DB::table('admin_menu')->where('parent_id', $support->id)->orderBy('order')->orderBy('id')->get(['id', 'title', 'uri', 'order']);
            $order = (int) $kids->max('order') + 1;
            foreach ($kids as $k) {
                if (stripos((string) $k->title, 'setting') !== false || stripos((string) $k->uri, 'setting') !== false) {
                    $order = (int) $k->order;
                    // a row the owner arranged by hand (arranged = 1) keeps its order
                    DB::table('admin_menu')->where('parent_id', $support->id)->where('order', '>=', $order)
                        ->when(Schema::hasColumn('admin_menu', 'arranged'), fn ($q) => $q->where(fn ($w) => $w->whereNull('arranged')->orWhere('arranged', 0)))
                        ->increment('order');
                    break;
                }
            }
            DB::table('admin_menu')->where('id', $row->id)->update(['parent_id' => $support->id, 'order' => $order, 'updated_at' => now()]);

            $old = DB::table('admin_menu')->where('id', $row->parent_id)->first();
            if ($old && (int) $old->parent_id === 0 && $old->uri === null && $old->title === 'Profile'
                && ! DB::table('admin_menu')->where('parent_id', $old->id)->exists()) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->where('menu_id', $old->id)->delete();
                }
                DB::table('admin_menu')->where('id', $old->id)->delete();
            }
        });
    }

    public function down(): void
    {
        // nothing to undo: the row is only drawn elsewhere
    }
};
