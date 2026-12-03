<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The recharge center menu row and the permissions of the coin packages used to be written by the base seeders
 * (AdminMenuRebuildSeeder, PermissionTypeSeeder); the feature now plants them itself (slots.panel_menu / panel_permissions in
 * feature.json). On a server that already has them, this records the ones that exist as the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu row (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its admin types back for these permissions.
 *
 * It records and nothing else: no permission or role binding is created, changed or removed. A row that is not there is skipped (a fresh
 * install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'payment_gateways';

    private const KEYS = ['payment-coin', 'shipping-agency-payment-coin', 'coins'];

    private const VERBS = ['browse', 'create', 'edit', 'delete', 'show'];

    public function up(): void
    {
        $slugs = [];
        foreach (self::KEYS as $key) {
            foreach (self::VERBS as $verb) {
                $slugs[] = "{$verb}-{$key}";
            }
        }

        foreach (DB::table('admin_permissions')->whereIn('slug', $slugs)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        foreach (DB::table('admin_menu')->where('uri', 'payment-coins')->get(['id', 'uri']) as $leaf) {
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
