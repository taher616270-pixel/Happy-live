<?php

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\TestCase;

/**
 * database/schema/mysql-schema.sql builds a NEW database only; an install older than the baseline gets its tables and columns from `migrate`. A table
 * or column that exists only in the schema file is missing on every older install, and the first migration that reads it fails (10-31:
 * notification_templates, 82 migrations never ran). So every CREATE TABLE of the baseline is made by a Schema::create in a migration
 * (database/migrations, Modules/*\/Database/Migrations or Replays; guarded by hasTable), or is named below with the reason, and every column
 * the removed migrations added after 10-06 is added by the bridge (guarded by hasColumn) or is renamed by it.
 *
 * The lists only shrink. A table that gets a migration must leave them (a stale entry fails); a baseline table in neither the migrations nor the
 * lists fails; and a table of the lists whose baseline gains or loses a column fails until a migration carries the column (then the count goes
 * down in the same commit, never up).
 */
final class EveryBaselineTableHasAMigrationTest extends TestCase
{
    private const BRIDGE = 'database/migrations/2026_10_11_000000_bridge_the_tables_between_the_old_install_and_the_baseline.php';

    /** Laravel / package tables: they belong to the framework, not to this schema */
    private const STRUCTURAL = [
        'migrations', 'jobs', 'failed_jobs', 'sessions', 'password_resets', 'personal_access_tokens',
        'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring',
    ];

    /**
     * made by migrations older than 10-06 that the baseline folded away: every install worth upgrading has them (the bridge reaches back to 10-11).
     * table => the number of its baseline columns that are NOT added by the bridge (the 13 bridged columns are not counted).
     */
    private const OLDER_THAN_THE_OLDEST_UPGRADE = [
        'account_deletion_requests' => 10, 'admin_menu' => 9, 'admin_notifications' => 12, 'admin_operation_log' => 8, 'admin_permissions' => 9,
        'admin_query_logs' => 8, 'admin_role_menu' => 4, 'admin_role_permissions' => 4, 'admin_role_users' => 4, 'admin_roles' => 10,
        'admin_user_permissions' => 4, 'admin_users' => 20, 'app_features' => 10, 'ban_types' => 7, 'bans' => 21, 'brand_images' => 4,
        'codes' => 8, 'configs' => 10, 'delete_accounts' => 5, 'devices_token_histories' => 5, 'idempotency_keys' => 10, 'ips' => 6,
        'languages' => 12, 'official_messages' => 14, 'pages' => 8, 'permission_types' => 5, 'role_categories' => 8, 'search_histories' => 7,
        'settings' => 8, 'tickets' => 10, 'user_counters' => 6, 'user_devices_histories' => 6, 'user_settings' => 4, 'users' => 23,
    ];

    /** table => the columns of the baseline that the bridge adds (or renames from the old name) */
    private const BRIDGED_COLUMNS = [
        'bans' => ['expiry_notified_at'],
        'pages' => ['is_system'],
        'tickets' => ['is_guest', 'guest_device', 'guest_ip', 'admin_reply', 'replied_at', 'admin_reply_img', 'closed_at', 'first_replied_at'],
        'users' => ['uid', 'firebase_uid', 'is_first_login'],
    ];

    public function test_every_table_of_the_baseline_is_made_by_a_migration_or_named_with_its_reason(): void
    {
        $root = dirname(__DIR__, 3);
        $uncovered = array_values(array_diff(array_keys($this->baseline($root)), $this->tablesMadeByMigrations($root)));
        sort($uncovered);

        $listed = array_merge(self::STRUCTURAL, array_keys(self::OLDER_THAN_THE_OLDEST_UPGRADE));
        sort($listed);

        $this->assertSame([], array_values(array_diff($uncovered, $listed)), 'a table of database/schema/mysql-schema.sql with no Schema::create in any migration: an install older than the baseline never gets it. Create it in a migration guarded by hasTable.');
        $this->assertSame([], array_values(array_diff($listed, $uncovered)), 'listed as having no migration, but a migration creates it (or the baseline dropped it): take it out of the list.');
        $this->assertSame(array_values(array_unique($listed)), $listed, 'a table is in two lists');
    }

    public function test_a_listed_table_gets_no_new_column_without_a_migration(): void
    {
        $baseline = $this->baseline(dirname(__DIR__, 3));
        foreach (self::OLDER_THAN_THE_OLDEST_UPGRADE as $table => $count) {
            $columns = array_diff($baseline[$table], self::BRIDGED_COLUMNS[$table] ?? []);
            $this->assertCount($count, $columns, "{$table}: the baseline has " . count($columns) . " columns that no migration adds, the list says {$count}. A column that is new needs a migration (guarded by hasColumn), then it is not counted here.");
        }
    }

    public function test_every_bridged_column_is_in_the_baseline_and_added_or_renamed_by_the_bridge(): void
    {
        $root = dirname(__DIR__, 3);
        $baseline = $this->baseline($root);
        $bridge = (string) file_get_contents($root . '/' . self::BRIDGE);
        foreach (self::BRIDGED_COLUMNS as $table => $columns) {
            $this->assertMatchesRegularExpression("/hasTable\\('{$table}'\\)/", $bridge, $table);
            foreach ($columns as $column) {
                $this->assertContains($column, $baseline[$table], "{$table}.{$column} is not a column of the baseline any more: take it out of the bridge and the list");
                $this->assertMatchesRegularExpression("/['`]{$column}['`]/", $bridge, "{$table}.{$column} is not in the bridge");
            }
        }
        $this->assertMatchesRegularExpression('/hasColumn\(\'users\', \$new\)/', $bridge, 'the users columns are guarded by hasColumn');
        $this->assertMatchesRegularExpression('/Schema::hasColumn\(\'tickets\', \$name\)/', $bridge);
    }

    public function test_the_twelve_tables_an_older_install_lacks_are_created_by_the_bridge_where_missing(): void
    {
        $bridge = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::BRIDGE);
        $tables = [
            'admin_dashboard_sections', 'admin_notification_prefs', 'notification_templates', 'translation_app_deltas', 'user_activity_days',
            'user_notification_prefs', 'translation_keys', 'translation_values', 'translation_versions', 'translation_stats', 'feature_panel_rows', 'auth_email_codes',
        ];
        foreach ($tables as $table) {
            $this->assertMatchesRegularExpression("/hasTable\\('{$table}'\\)/", $bridge, $table);
            $this->assertMatchesRegularExpression("/Schema::create\\('{$table}'/", $bridge, $table);
        }
    }

    /** @return array<string, list<string>> table => its columns, from the CREATE TABLE of the baseline */
    private function baseline(string $root): array
    {
        $sql = (string) file_get_contents($root . '/database/schema/mysql-schema.sql');
        preg_match_all('/^CREATE TABLE `([^`]+)` \((.*?)^\) ENGINE/ms', $sql, $tables, PREG_SET_ORDER);
        $this->assertNotEmpty($tables, 'no CREATE TABLE found in the schema file');
        $out = [];
        foreach ($tables as [$_, $name, $body]) {
            preg_match_all('/^  `([^`]+)` /m', $body, $columns);
            $out[$name] = $columns[1];
        }

        return $out;
    }

    /** @return list<string> */
    private function tablesMadeByMigrations(string $root): array
    {
        $dirs = array_merge(glob($root . '/database/migrations') ?: [], glob($root . '/Modules/*/Database/Migrations') ?: [], glob($root . '/Modules/*/Database/Replays') ?: []);
        $made = [];
        foreach ($dirs as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match_all('/(?:Schema::|->)create\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/', $code, $found)) {
                    array_push($made, ...$found[1]);
                }
                if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)/i', $code, $found)) {
                    array_push($made, ...$found[1]);
                }
            }
        }

        return array_values(array_unique($made));
    }
}
