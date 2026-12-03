<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The permissions of the agents' payout methods page used to be written by the base seeder PermissionTypeSeeder; the add-on now plants
 * them itself (slots.panel_permissions in feature.json). On a server that already has them, this records the ones that exist as the
 * add-on's own in feature_panel_rows, so that PermissionTypeSeeder, which truncates permission_types, gets their admin types back
 * (PanelSlotsApplier::restoreEnabledTypes puts back recorded ones only).
 *
 * It records and nothing else: no permission or role binding is created, changed or removed. A row that is not there is skipped (a fresh
 * install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'charge_agency';

    private const PERMISSIONS = [
        'browse-payment-gat-way', 'create-payment-gat-way', 'edit-payment-gat-way', 'delete-payment-gat-way', 'show-payment-gat-way',
        'browse-agency-manger-setting', 'edit-agency-manger-setting', 'delete-agency-manger-setting',
    ];

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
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
