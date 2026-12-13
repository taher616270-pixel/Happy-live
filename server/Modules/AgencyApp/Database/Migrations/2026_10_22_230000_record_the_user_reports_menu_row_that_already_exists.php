<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The User Reports page (uri report_users) moved from the base to the agencies feature: it plants its own menu row now
 * (slots.panel_menu in feature.json). On a server that already has the row this records it as the feature's own, so that
 * switching the module off hides it (PanelMenuGate hides only recorded rows). It records and nothing else: nobody gains or loses a
 * right. Safe to run any number of times.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        foreach (DB::table('admin_menu')->where('uri', 'report_users')->get(['id', 'uri']) as $leaf) {
            $this->record($leaf->uri, (int) $leaf->id);
        }
    }

    public function down(): void
    {
        // nothing to undo: a record is not data; feature_panel_rows is the base's table
    }

    private function record(string $key, int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(
            ['feature_slug' => 'agencies', 'kind' => 'menu', 'ref_key' => $key],
            ['ref_id' => $id, 'created_at' => now()],
        );
    }
};
