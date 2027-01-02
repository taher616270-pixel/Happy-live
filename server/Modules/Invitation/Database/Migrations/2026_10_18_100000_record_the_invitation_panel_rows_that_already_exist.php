<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 1 / I2: the invitation menu rows and permissions used to be written by the base seeders; the feature now plants
 * them itself (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this records
 * the ones that exist as the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its admin types back for these permissions
 *    (PanelSlotsApplier::restoreEnabledTypes puts back recorded ones only).
 *
 * It records and nothing else: no menu row, permission or role binding is created, changed or removed. A row that is
 * not there is skipped (a fresh install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'invite_code';

    private const PERMISSIONS = [
        'browse-user-parent', 'browse-invitation-code', 'browse-invitation-code-setting',
        'edit-invitation-code-setting', 'invite-switch-users', 'invite-switch-hosts',
    ];

    private const LEAVES = ['parent-users', 'invitation-code/settings'];

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Invitation Code')->whereNull('uri')->first(['id']);
        if ($section !== null) {
            $this->record('menu', 'section:Invitation Code', (int) $section->id);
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
