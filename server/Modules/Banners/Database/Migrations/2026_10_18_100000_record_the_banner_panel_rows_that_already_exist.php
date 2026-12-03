<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The banner menu rows and permissions used to be written by the base seeders; the feature now plants them itself
 * (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this records the ones that
 * exist as the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its admin types back for these permissions
 *    (PanelSlotsApplier::restoreEnabledTypes puts back recorded ones only).
 *
 * It records and nothing else: no menu row, permission or role binding is created, changed or removed. The section
 * "Banners & Splash" is not recorded: the base keeps it (the official messages live in it). A row that is not there is
 * skipped (a fresh install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'banners_splash';

    private const PERMISSIONS = [
        'action-switch-banner', 'browse-banner', 'create-banner', 'edit-banner', 'delete-banner', 'show-banner',
        'browse-banner-setting', 'browse-splash', 'create-splash', 'edit-splash', 'delete-splash', 'show-splash',
        'browse-country-banners', 'create-country-banners', 'edit-country-banners', 'delete-country-banners',
        'add-switch-country-banners', 'history-switch-country-banners',
    ];

    private const LEAVES = ['home_carousels', 'home-carousel-settings', 'banners'];

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        foreach (DB::table('admin_menu')->whereIn('uri', self::LEAVES)->get(['id', 'uri']) as $leaf) {
            $this->record('menu', $leaf->uri, (int) $leaf->id);
        }
    }

    public function down(): void
    {
        // nothing to undo: a record is not data; feature_panel_rows is the base's table
    }

    private function record(string $kind, string $key, int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(
            ['feature_slug' => self::SLUG, 'kind' => $kind, 'ref_key' => $key],
            ['ref_id' => $id, 'created_at' => now()],
        );
    }
};
