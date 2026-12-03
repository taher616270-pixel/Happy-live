<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The XP settings are a tab of the settings page only (owner 2026-11-16): the menu row «Work Settings» (uri settings?tab=workSettings) under Levels is gone.
 * Only the row the feature owns is removed (the one under the Levels section / recorded as the feature's own); no setting, no permission, no role.
 * The row and the role links to it (admin_role_menu) are copied to storage/app/backups first; `down` puts them back. Safe to run any number of times.
 */
return new class extends Migration
{
    private const URI = 'settings?tab=workSettings';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $ids = [];
        if (Schema::hasTable('feature_panel_rows')) {
            $ids = DB::table('feature_panel_rows')->where('feature_slug', 'levels')->where('kind', 'menu')->where('ref_key', self::URI)->pluck('ref_id')->all();
        }
        $sections = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Levels')->whereNull('uri')->pluck('id')->all();
        if ($sections !== []) {
            $ids = array_merge($ids, DB::table('admin_menu')->whereIn('parent_id', $sections)->where('uri', self::URI)->pluck('id')->all());
        }

        $rows = [];
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if ($ids !== []) {
            $rows = DB::table('admin_menu')->whereIn('id', $ids)->where('uri', self::URI)->get()->all();
        }
        if ($rows !== []) {
            $menuIds = array_map(fn ($r) => $r->id, $rows);
            $links = Schema::hasTable('admin_role_menu') ? DB::table('admin_role_menu')->whereIn('menu_id', $menuIds)->get()->all() : [];
            $dir = storage_path('app/backups');
            File::ensureDirectoryExists($dir);
            if (File::put($dir . '/levels-removed-menu-' . now()->format('Ymd-His') . '.json', json_encode(['menu' => $rows, 'role_menu' => $links], JSON_UNESCAPED_UNICODE)) === false) {
                throw new RuntimeException('could not save the menu row before removing it');
            }
            DB::transaction(function () use ($menuIds) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $menuIds)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $menuIds)->delete();
            });
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('feature_slug', 'levels')->where('kind', 'menu')->where('ref_key', self::URI)->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }
        $saved = collect(File::glob(storage_path('app/backups/levels-removed-menu-*.json')))->sort()->last();
        $data = $saved ? json_decode(File::get($saved), true) : null;
        if (! is_array($data)) {
            return;
        }
        foreach ($data['menu'] ?? [] as $row) {
            if (! DB::table('admin_menu')->where('id', $row['id'])->exists()) {
                DB::table('admin_menu')->insert($row);
            }
        }
        foreach ($data['role_menu'] ?? [] as $link) {
            if (Schema::hasTable('admin_role_menu') && DB::table('admin_roles')->where('id', $link['role_id'])->exists() && DB::table('admin_menu')->where('id', $link['menu_id'])->exists()
                && ! DB::table('admin_role_menu')->where('role_id', $link['role_id'])->where('menu_id', $link['menu_id'])->exists()) {
                DB::table('admin_role_menu')->insert($link);
            }
        }
    }
};
