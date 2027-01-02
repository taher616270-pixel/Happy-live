<?php

use App\Features\PanelSettingsLast;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The target pages (owner 11-18): the system, the levels and the unit each a page of its own under Agencies. The old screens' sidebar rows
 * - the unit screen (uri unit-target) and the old target grid (uri targets) - were retired from the planted menu long ago, yet an old
 * server may still hold them, where they open a URL that now only lands on a new page. They leave here with their role bindings and
 * their ownership records; the new pages are planted by the Targets manifest, and the section's settings pages go back to its end.
 *
 * A row the owner arranged by hand in Menu Order (arranged = 1) is not removed. Running it again changes nothing.
 * down(): nothing - the rows only pointed at URLs that redirect.
 */
return new class extends Migration {
    private const URIS = ['unit-target', 'targets', '/unit-target', '/targets'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }
        $rows = DB::table('admin_menu')->whereIn('uri', self::URIS)
            ->when(Schema::hasColumn('admin_menu', 'arranged'), fn ($q) => $q->where(fn ($w) => $w->whereNull('arranged')->orWhere('arranged', 0)))
            ->pluck('id');
        if ($rows->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($rows): void {
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->whereIn('menu_id', $rows)->delete();
            }
            if (Schema::hasTable('feature_panel_rows')) {
                DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('ref_id', $rows)->delete();
            }
            DB::table('admin_menu')->whereIn('id', $rows)->delete();
            PanelSettingsLast::apply();
        });
    }

    public function down(): void
    {
        // nothing to undo: the rows only pointed at URLs that redirect
    }
};
