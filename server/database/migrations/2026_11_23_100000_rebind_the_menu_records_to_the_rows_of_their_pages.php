<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A rebuild of admin_menu (11-20, every client) handed the row ids out again and left feature_panel_rows pointing at the old ones, so the menu row of a
 * closed feature (tribe_periods, milestones, user-history-rewards, view/reels, position-settings) was not hidden and its click was a 404.
 * Each menu record whose uri names exactly ONE row gets that row's id (only ref_id is written, nothing is deleted); a record with several rows or none
 * is left as it is, and a section (a title is not a page: the base has sections of the same title) is never touched (php artisan panel:menu-audit lists them).
 * The gate follows the uri meanwhile, so the sidebar is right either way. Safe to run any number of times.
 *
 * Plain queries only: --migrate-first ships the migrations without the application code (App\Features\MenuRefs is the same rule for the command and the audit).
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || ! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        $records = DB::table('feature_panel_rows')->where('kind', 'menu')->whereNotNull('ref_id')->where('ref_key', 'not like', 'section:%')->get(['id', 'ref_key', 'ref_id']);
        if ($records->isEmpty()) {
            return;
        }

        $byUri = [];
        foreach ($records->pluck('ref_key')->unique()->chunk(200) as $keys) {
            $wanted = [];
            foreach ($keys as $key) {
                $wanted[] = $key;
                $wanted[] = '/' . $key;
            }
            foreach (DB::table('admin_menu')->whereIn('uri', $wanted)->get(['id', 'uri']) as $row) {
                $byUri[ltrim((string) $row->uri, '/')][] = (int) $row->id;
            }
        }

        $changed = 0;
        foreach ($records as $record) {
            $ids = $byUri[(string) $record->ref_key] ?? [];
            if (in_array((int) $record->ref_id, $ids, true) || count($ids) !== 1) {
                continue;
            }
            DB::table('feature_panel_rows')->where('id', $record->id)->update(['ref_id' => $ids[0]]);
            $changed++;
        }
        if ($changed > 0) {
            // the sidebar fragments are keyed by this epoch (App\Admin\Support\PanelFragmentCache::bump(), the same write); the cache being down must not stop the repair
            try {
                Cache::forever('panel_fragment_epoch', (string) hrtime(true));
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        // a data repair: the old ids pointed at nothing
    }
};
