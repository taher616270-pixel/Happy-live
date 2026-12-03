<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The live-rooms menu row and its permissions used to be written by the base seeders; the feature now plants them itself
 * (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this records the ones that exist as
 * the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu row (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets the types of these permissions back from the record.
 *
 * It records and nothing else: no row is created, changed or removed. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'live';

    private const PERMISSIONS = ['browse-live-rooms', 'show-live-rooms', 'edit-live-rooms', 'delete-live-rooms', 'create-live-rooms'];

    private const LEAF = 'live-rooms';

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        foreach (DB::table('admin_menu')->where('uri', self::LEAF)->get(['id', 'uri']) as $leaf) {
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
