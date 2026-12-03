<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The levels menu rows and permissions used to be written by the base seeders (AdminMenuRebuildSeeder, PermissionTypeSeeder); the
 * feature now plants them itself (slots.panel_menu / panel_permissions in feature.json). On a server that already has them, this
 * records the ones that exist as the feature's own in feature_panel_rows, so that
 *  - switching the module off hides its menu rows (PanelMenuGate hides only recorded rows), and
 *  - PermissionTypeSeeder, which truncates permission_types, gets its admin types back for these permissions.
 *
 * It records and nothing else: no permission, menu row or role binding is created, changed or removed. A row that is not there is
 * skipped (a fresh install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'levels';

    private const KEYS = [
        'level' => ['browse', 'create', 'delete', 'edit', 'show'],
        'level-user-history' => ['browse'],
        'level-interval' => ['browse', 'create', 'delete', 'edit', 'show'],
        'reward-level-interval' => ['browse', 'create', 'delete', 'edit', 'show'],
        'level-rewards-history' => ['browse'],
    ];

    private const LEAVES = ['vips', 'change-level-histories', 'settings?tab=workSettings'];

    public function up(): void
    {
        if (! Schema::hasTable('feature_panel_rows')) {
            return;
        }

        $slugs = [];
        foreach (self::KEYS as $key => $verbs) {
            foreach ($verbs as $verb) {
                $slugs[] = $verb . '-' . $key;
            }
        }

        foreach (DB::table('admin_permissions')->whereIn('slug', $slugs)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Levels')->whereNull('uri')->first(['id']);
        if ($section !== null) {
            $this->record('menu', 'section:Levels', (int) $section->id);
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
