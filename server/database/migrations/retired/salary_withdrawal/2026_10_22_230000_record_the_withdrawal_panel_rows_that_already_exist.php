<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Withdrawal Settings and Withdrawal Methods pages and the permissions of the withdrawal methods and the withdrawal requests
 * moved from the base to the withdrawal add-on: it plants them itself now (slots.panel_menu / panel_permissions in feature.json).
 * On a server that already has them, this records the ones that exist as the add-on's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its types back for these permissions.
 *
 * It records and nothing else: nobody gains or loses a right. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'salary_withdrawal';

    private const LEAVES = ['withdrawal-settings', 'withdraw-types'];

    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        $slugs = ['browse-earning-withdrawal-requests'];
        foreach (['user-withdrawal', 'withdraw-type', 'transaction-request-problem'] as $key) {
            foreach (['browse', 'create', 'delete', 'edit', 'show'] as $verb) {
                $slugs[] = "{$verb}-{$key}";
            }
        }

        foreach (DB::table('admin_permissions')->whereIn('slug', $slugs)->get(['id', 'slug']) as $p) {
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
