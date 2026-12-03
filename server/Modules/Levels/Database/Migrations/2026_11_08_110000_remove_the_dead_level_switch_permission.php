<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The permission `level-switch-users` gated the direct edit of a user's levels and the old add-exp action. Both are gone (the one way to give exp by hand is
 * the grant page, under `levels.add-exp`), so nothing asks for the permission any more. The row, the roles that hold it and the feature's record of it are
 * removed; they are copied to a backup file first and `down` puts them back.
 */
return new class extends Migration
{
    private const SLUG = 'level-switch-users';

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }

        $permission = DB::table('admin_permissions')->where('slug', self::SLUG)->first();
        if ($permission === null) {
            $this->forgetTheRecord();

            return;
        }

        $roles = Schema::hasTable('admin_role_permissions')
            ? DB::table('admin_role_permissions')->where('permission_id', $permission->id)->get()->all()
            : [];

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/levels-removed-permission-' . now()->format('Ymd-His') . '.json';
        if (File::put($file, json_encode(['permission' => $permission, 'roles' => $roles], JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException('could not save the permission before removing it');
        }

        DB::transaction(function () use ($permission) {
            if (Schema::hasTable('admin_role_permissions')) {
                DB::table('admin_role_permissions')->where('permission_id', $permission->id)->delete();
            }
            DB::table('admin_permissions')->where('id', $permission->id)->delete();
        });
        $this->forgetTheRecord();
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_permissions') || DB::table('admin_permissions')->where('slug', self::SLUG)->exists()) {
            return;
        }

        $saved = collect(File::glob(storage_path('app/backups/levels-removed-permission-*.json')))->sort()->last();
        $data = $saved ? json_decode(File::get($saved), true) : null;
        if (! is_array($data) || ! isset($data['permission'])) {
            return;
        }

        $row = $data['permission'];
        DB::table('admin_permissions')->insert($row);
        foreach ($data['roles'] ?? [] as $link) {
            if (Schema::hasTable('admin_role_permissions') && DB::table('admin_roles')->where('id', $link['role_id'])->exists()) {
                DB::table('admin_role_permissions')->insert($link);
            }
        }
    }

    private function forgetTheRecord(): void
    {
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('feature_slug', 'levels')->where('kind', 'permission')->where('ref_key', self::SLUG)->delete();
        }
    }
};
