<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Agencies menu rows and permissions used to be written by the base seeders; the add-on now plants them itself
 * (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this records the ones that exist
 * as the add-on's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its types back for these permissions.
 *
 * It records and nothing else: nobody gains or loses a right. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'agencies';

    private const PERMISSIONS = [
        'accept-agency-request-agencies',
        'browse-agencies',
        'browse-agencies-join-requests',
        'browse-agency-settings',
        'browse-agent-request',
        'browse-earning-payout-history',
        'browse-host-agencies-report',
        'browse-host-agency-earnings',
        'browse-host-earnings',
        'browse-hosts-target',
        'browse-remaining-diamonds-history',
        'browse-reports',
        'browse-request-agencies',
        'browse-request-agency-history',
        'browse-reset-user-earnings',
        'browse-target',
        'browse-target-earnings',
        'browse-user-agent-target',
        'change-users-agency-switch-agencies',
        'charge-history-switch-agencies',
        'create-agencies',
        'create-agencies-join-requests',
        'create-agent-request',
        'create-recommendation-agencies',
        'create-reset-user-earnings',
        'create-target',
        'delete-agencies-join-requests',
        'delete-agent-request',
        'delete-recommendation-agencies',
        'delete-reset-user-earnings',
        'delete-target',
        'earnings-transfer-switch-agencies',
        'edit-agencies',
        'edit-agencies-join-requests',
        'edit-agency-settings',
        'edit-recommendation-agencies',
        'edit-reset-user-earnings',
        'edit-target',
        'edit-target-earnings',
        'join-switch-agencies',
        'kick-switch-agencies',
        'make-admin-switch-agencies',
        'member-switch-agencies',
        'refuse-agency-request-agencies',
        'remove-admin-switch-agencies',
        'show-agencies',
        'show-agencies-join-requests',
        'show-recommendation-agencies',
        'show-reset-user-earnings',
        'show-target',
        'target-switch-agencies',
        'browse-achieved-Target',
        'browse-agencyUserJob',
        'browse-hosts',
        'browse-users-Wallet',
        'can-Play-host-switch-hosts',
        'chang-agency-switch-hosts',
        'charge-switch-hosts',
        'create-achieved-Target',
        'create-agencyUserJob',
        'create-hosts',
        'delete-achieved-Target',
        'delete-hosts',
        'edit-achieved-Target',
        'edit-agencyUserJob',
        'edit-hosts',
        'kick-agency-host-switch-hosts',
        'kick-family-host-switch-hosts',
        'show-achieved-Target',
        'show-hosts',
    ];

    private const LEAVES = [
        'agencies',
        'host-agency-earnings',
        'ag/users',
        'host-earnings',
        'agency_join_requests',
        'agency-settings',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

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
