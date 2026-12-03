<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const PERMISSIONS = ['browse-group-chat', 'create-group-chat', 'delete-group-chat', 'edit-group-chat', 'show-group-chat'];

    private const SUFFIX = '_world_chat_backup_20261102';

    public function up(): void
    {
        if (Schema::hasTable('admin_menu')) {
            $this->copy('admin_menu', 'uri', ['chat/view']);
            DB::table('admin_menu')->where('uri', 'chat/view')->delete();
        }

        if (Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id')->all();
            if ($ids !== []) {
                $this->copy('admin_permissions', 'id', $ids);
                if (Schema::hasTable('permission_types')) {
                    $this->copy('permission_types', 'permission_id', $ids);
                    DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
                }
                if (Schema::hasTable('admin_role_permissions')) {
                    $this->copy('admin_role_permissions', 'permission_id', $ids);
                    DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
                }
                if (Schema::hasTable('admin_user_permissions')) {
                    $this->copy('admin_user_permissions', 'permission_id', $ids);
                    DB::table('admin_user_permissions')->whereIn('permission_id', $ids)->delete();
                }
                DB::table('admin_permissions')->whereIn('id', $ids)->delete();
            }
        }

        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('feature_slug', 'chat_world')->delete();
        }
        if (Schema::hasTable('app_features')) {
            DB::table('app_features')->where('slug', 'chat_world')->delete();
        }
        Cache::flush();
    }

    public function down(): void
    {
        foreach (['admin_menu', 'admin_permissions', 'permission_types', 'admin_role_permissions', 'admin_user_permissions'] as $table) {
            $backup = $table . self::SUFFIX;
            if (Schema::hasTable($table) && Schema::hasTable($backup)) {
                DB::statement("INSERT IGNORE INTO `{$table}` SELECT * FROM `{$backup}`");
            }
        }
        Cache::flush();
    }

    private function copy(string $table, string $column, array $values): void
    {
        $backup = $table . self::SUFFIX;
        if (! DB::table($table)->whereIn($column, $values)->exists()) {
            return;
        }
        if (! Schema::hasTable($backup)) {
            DB::statement("CREATE TABLE `{$backup}` AS SELECT * FROM `{$table}` WHERE 1 = 0");
        }
        $marks = implode(',', array_fill(0, count($values), '?'));
        DB::insert("INSERT INTO `{$backup}` SELECT * FROM `{$table}` WHERE `{$column}` IN ({$marks})", array_values($values));
    }
};
