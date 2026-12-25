<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The charisma levels screen (its menu row and its five permissions) is the rooms' own now (the charisma is a setting of the rooms,
 * not an add-on). On a server that already has them (planted by the old add-on, or by the base seeders before it), this records the ones that exist
 * as the rooms' own in feature_panel_rows, next to the add-on's records (which are left as they are), so that switching the rooms off hides the
 * screen and PermissionTypeSeeder gives its admin types back.
 *
 * It records and nothing else: no menu row, permission or role binding is created, changed or removed. A row that is not there is skipped (a fresh
 * install plants it with feature:install). Safe to run any number of times.
 */
return new class extends Migration {
    private const SLUG = 'voice_rooms';

    private const PERMISSIONS = [
        'browse-charisma-levels',
        'create-charisma-levels',
        'edit-charisma-levels',
        'delete-charisma-levels',
        'show-charisma-levels',
    ];

    private const LEAVES = [
        'charisma-levels',
    ];

    private const SECTIONS = [
    ];

    public function up(): void
    {
        foreach (DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->get(['id', 'slug']) as $p) {
            $this->record('permission', $p->slug, (int) $p->id);
        }

        foreach (self::SECTIONS as $title) {
            $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', $title)->whereNull('uri')->first(['id']);
            if ($section !== null) {
                $this->record('menu', 'section:' . $title, (int) $section->id);
            }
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
