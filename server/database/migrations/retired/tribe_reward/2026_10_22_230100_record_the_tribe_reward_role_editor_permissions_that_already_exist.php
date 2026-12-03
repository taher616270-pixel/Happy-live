<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The role-editor permissions of this feature used to be planted by the base seeder; the feature declares them itself now
 * (slots.panel_permissions in feature.json). On a server that already has them this records them as the feature's own in
 * feature_panel_rows, so PermissionTypeSeeder (which truncates permission_types) gets their types back. It records and nothing else:
 * nobody gains or loses a right. Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'tribe_reward';

    private const PERMISSIONS = array (
  0 => 'browse-tribe-periods',
  1 => 'create-tribe-periods',
  2 => 'delete-tribe-periods',
  3 => 'edit-tribe-periods',
  4 => 'show-tribe-periods',
  5 => 'browse-tribe-tops',
  6 => 'create-tribe-tops',
  7 => 'delete-tribe-tops',
  8 => 'edit-tribe-tops',
  9 => 'show-tribe-tops',
  10 => 'browse-tribe-rewards',
  11 => 'create-tribe-rewards',
  12 => 'delete-tribe-rewards',
  13 => 'edit-tribe-rewards',
  14 => 'show-tribe-rewards',
);

    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            DB::table('feature_panel_rows')->updateOrInsert(
                ['feature_slug' => self::SLUG, 'kind' => 'permission', 'ref_key' => $p->slug],
                ['ref_id' => (int) $p->id, 'created_at' => now()],
            );
        }
    }

    public function down(): void
    {
        // nothing to undo: a record is not data; feature_panel_rows is the base's table
    }
};
