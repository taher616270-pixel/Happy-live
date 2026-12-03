<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The event period add-on (period_event) is gone: it had no table of its own, and its screen, API and report tab went with it. A server
 * that had it keeps every weekly_stars / rewards / winners row it wrote (nothing in those tables is touched); this only forgets what the
 * add-on registered: its switch row in app_features, its entries in the installed-features files, the records the feature kept of its
 * panel rows, its menu leaf and its five permissions (the permission rows with their types and bindings are copied first into
 * *_event_period_backup_20261107 tables, and down() puts them back).
 */
return new class extends Migration {
    private const SLUGS = ['browse-event-period', 'create-event-period', 'edit-event-period', 'delete-event-period', 'show-event-period'];

    private const SUFFIX = '_event_period_backup_20261107';

    public function up(): void
    {
        if (Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_permissions')->whereIn('slug', self::SLUGS)->pluck('id')->all();
            if ($ids !== []) {
                foreach (['admin_permissions' => 'id', 'permission_types' => 'permission_id', 'admin_role_permissions' => 'permission_id', 'admin_user_permissions' => 'permission_id'] as $table => $column) {
                    if (Schema::hasTable($table)) {
                        $this->copy($table, $column, $ids);
                    }
                }
                foreach (['permission_types', 'admin_role_permissions', 'admin_user_permissions'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->whereIn('permission_id', $ids)->delete();
                    }
                }
                DB::table('admin_permissions')->whereIn('id', $ids)->delete();
            }
        }
        if (Schema::hasTable('admin_menu')) {
            DB::table('admin_menu')->where('uri', 'event-period')->delete();
        }
        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->where('feature_slug', 'period_event')->delete();
        }
        if (Schema::hasTable('app_features')) {
            DB::table('app_features')->where('slug', 'period_event')->delete();
        }
        Cache::forget('app_feature_status_period_event');
        Cache::flush();

        $statuses = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $this->forget($statuses, ['EventPeriod']);
        $this->forget((preg_replace('/\.json$/', '', $statuses) ?? $statuses) . '_versions.json', ['period_event']);
    }

    public function down(): void
    {
        foreach (['admin_permissions', 'permission_types', 'admin_role_permissions', 'admin_user_permissions'] as $table) {
            $backup = $table . self::SUFFIX;
            if (Schema::hasTable($table) && Schema::hasTable($backup)) {
                DB::statement("INSERT IGNORE INTO `{$table}` SELECT * FROM `{$backup}`");
            }
        }
        Cache::flush();
    }

    private function copy(string $table, string $column, array $ids): void
    {
        $backup = $table . self::SUFFIX;
        if (! DB::table($table)->whereIn($column, $ids)->exists()) {
            return;
        }
        if (! Schema::hasTable($backup)) {
            DB::statement("CREATE TABLE `{$backup}` AS SELECT * FROM `{$table}` WHERE 1 = 0");
        }
        DB::statement("INSERT INTO `{$backup}` SELECT * FROM `{$table}` WHERE `{$column}` IN (" . implode(',', array_map('intval', $ids)) . ')');
    }

    /** @param string[] $keys */
    private function forget(string $file, array $keys): void
    {
        $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($doc) || array_intersect_key($doc, array_flip($keys)) === []) {
            return;
        }

        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode(array_diff_key($doc, array_flip($keys)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (! @rename($tmp, $file)) {
            @unlink($file);
            rename($tmp, $file);
        }
    }
};
