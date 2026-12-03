<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The base migration 2026_08_29_050000 parked menu rows for pages that had a route and no menu row, with no permission. The migrations
 * of the modules that give those rows their permission (2026_10_31_110000) and record them as the feature's own do not run while the
 * module is off, so the rows stayed with no permission and no owner and the integrity check of AdminMenuRebuildSeeder refused the seed.
 * This records each row as its feature's (feature_panel_rows), so the sidebar hides it while the module is off and the seeder lets it be;
 * the module's own migration gives the permission when the module is switched on. A row that is not there is skipped, a permission is
 * never touched, no row is deleted. Safe to run any number of times.
 */
return new class extends Migration {
    /** uri => feature slug */
    private const ROWS = [
        'tribe_periods' => 'tribe_reward',
        'milestones' => 'milestones',
        'ranking-types' => 'ranking_rewards',
        'winner-rankings' => 'ranking_rewards',
        'user-history-rewards' => 'role_rewards',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || ! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        foreach (self::ROWS as $uri => $slug) {
            $leaf = DB::table('admin_menu')->where('uri', $uri)->orderBy('id')->first(['id']);
            if ($leaf) {
                DB::table('feature_panel_rows')->updateOrInsert(
                    ['feature_slug' => $slug, 'kind' => 'menu', 'ref_key' => $uri],
                    ['ref_id' => (int) $leaf->id, 'created_at' => now()],
                );
            }
        }
    }

    public function down(): void
    {
        // a data repair: nothing to undo
    }
};
