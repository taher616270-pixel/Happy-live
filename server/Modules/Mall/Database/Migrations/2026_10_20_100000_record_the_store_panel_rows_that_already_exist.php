<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The store's menu rows and permissions used to be written by the base seeders; the feature now plants them itself (slots.panel_menu /
 * panel_permissions in feature.json). On a server that already has them, this records the ones that exist as the feature's own in
 * feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gives these permissions their admin types back.
 *
 * It records and changes nothing else: nobody gains or loses a right. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'mall';

    private const PERMISSIONS = [
        'browse-store', 'create-store', 'edit-store', 'delete-store', 'show-store',
        'browse-wares', 'create-wares', 'edit-wares', 'delete-wares', 'show-wares',
        'browse-gift-from-the-store', 'create-gift-from-the-store', 'gift-switch-gift-from-the-store',
    ];

    private const LEAVES = ['wares', 'store-types', 'wares_dedicate'];

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Store')->whereNull('uri')->first(['id']);
        if ($section !== null) {
            $this->record('menu', 'section:Store', (int) $section->id);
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
