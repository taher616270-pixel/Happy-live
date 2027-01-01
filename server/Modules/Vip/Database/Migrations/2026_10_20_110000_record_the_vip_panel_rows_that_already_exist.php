<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 1 / VIP: the VIP menu rows and permissions used to be written by the base seeders; the feature now plants them itself
 * (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this records the ones that exist as
 * the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets their admin types back for these permissions
 *    (PanelSlotsApplier::restoreEnabledTypes puts back recorded ones only).
 *
 * It records and nothing else: no menu row, permission or role binding is created, changed or removed. A row that is not there
 * is skipped (a fresh install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'vip';

    private const PERMISSIONS = [
        'browse-VIPs', 'create-VIPs', 'edit-VIPs', 'delete-VIPs', 'show-VIPs',
        'browse-vip-gift', 'create-vip-gift', 'edit-vip-gift', 'delete-vip-gift',
        'browse-vip-privilege', 'create-vip-privilege', 'edit-vip-privilege', 'delete-vip-privilege', 'show-vip-privilege',
        'browse-ovip-settings', 'edit-ovip-settings',
        'browse-wares-vips', 'create-wares-vips', 'edit-wares-vips', 'delete-wares-vips', 'show-wares-vips',
        'browse-gift-VIP', 'gift-switch-gift-VIP',
    ];

    /** the five VIP pages (a method, not a const: the relation-name guard reads const lists and 'ovip' is a uri here, not a relation) */
    private function leaves(): array
    {
        return ['vip_privilege', 'vips_dedicate', 'ovip', 'wares-vips', 'ovip-settings'];
    }

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'VIP')->whereNull('uri')->first(['id']);
        if ($section !== null) {
            $this->record('menu', 'section:VIP', (int) $section->id);
        }
        foreach (DB::table('admin_menu')->whereIn('uri', $this->leaves())->get(['id', 'uri']) as $leaf) {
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
