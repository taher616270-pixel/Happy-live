<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The baseline (database/schema/mysql-schema.sql) loads on an empty database only; an install older than 10-22 reaches 2026_10_31_000000 without
 * the tables and columns the removed migrations made, and `migrate` dies there (Table 'notification_templates' doesn't exist) with the rest never run.
 * 2026_10_11_000000_bridge_the_tables_between_the_old_install_and_the_baseline makes them. Proved on real scratch MySQL databases:
 *   (a) an install shaped like Meow Live's (the 5 tables and the 13 columns gone, users under the old names, expires_at with no default) and
 *       one that also lacks the other 7 tables: a full `migrate` passes to the last migration, the tables and columns are the baseline's, the rows are kept/filled;
 *   (b) a database built from the baseline: the bridge changes nothing;
 *   (c) the bridge run twice leaves what the first run left.
 * A full migrate takes minutes on the shared server, so (a) runs it once per shape.
 */
final class BridgeTheOldInstallToTheBaselineTest extends TestCase
{
    private const BRIDGE = 'database/migrations/2026_10_11_000000_bridge_the_tables_between_the_old_install_and_the_baseline.php';

    private const FIVE = ['admin_dashboard_sections', 'admin_notification_prefs', 'notification_templates', 'translation_app_deltas', 'user_activity_days'];

    private const SEVEN = ['user_notification_prefs', 'translation_values', 'translation_keys', 'translation_versions', 'translation_stats', 'feature_panel_rows', 'auth_email_codes'];

    private const PATCHED = ['bans', 'pages', 'tickets', 'users'];

    private const CONNECTION = 'bridge_scratch';

    /** @var list<string> */
    private array $databases = [];

    /** the tables of a baseline database that was migrated to the last migration, the way a new install is built: what a bridged one must end as */
    private static ?array $reference = null;

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);
        DB::purge('bridge_ref');
        foreach ($this->databases as $database) {
            $this->admin()->exec('DROP DATABASE IF EXISTS `' . $database . '`');
        }
        parent::tearDown();
    }

    private function admin(): \PDO
    {
        $c = config('database.connections.mysql');

        return new \PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }

    /** a scratch database named after this test database, built from the baseline file */
    private function scratch(string $suffix, string $connection = self::CONNECTION): \Illuminate\Database\Connection
    {
        $database = config('database.connections.mysql.database') . '_bridge_' . $suffix;
        $this->databases[] = $database;
        $admin = $this->admin();
        $admin->exec('DROP DATABASE IF EXISTS `' . $database . '`');
        $admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        config(['database.connections.' . $connection => array_merge(config('database.connections.mysql'), ['database' => $database])]);
        DB::purge($connection);
        $db = DB::connection($connection);
        $db->unprepared((string) file_get_contents(base_path('database/schema/mysql-schema.sql')));

        return $db;
    }

    /** the shape of an install that predates 10-22 (what Meow Live had), with rows that the removed migrations used to fill */
    private function makeItMeowShaped(\Illuminate\Database\Connection $db, bool $alsoWithoutTheSeven): void
    {
        $drop = $alsoWithoutTheSeven ? array_merge(self::FIVE, self::SEVEN) : self::FIVE;
        foreach ($drop as $table) {
            $db->statement('SET FOREIGN_KEY_CHECKS = 0');
            $db->statement("DROP TABLE `{$table}`");
        }
        $db->statement('SET FOREIGN_KEY_CHECKS = 1');

        $db->statement('ALTER TABLE `bans` DROP INDEX `bans_expiry_notice_index`, DROP COLUMN `expiry_notified_at`');
        $db->statement('ALTER TABLE `pages` DROP COLUMN `is_system`');
        $db->statement('ALTER TABLE `tickets` DROP COLUMN `is_guest`, DROP COLUMN `guest_device`, DROP COLUMN `guest_ip`, DROP COLUMN `admin_reply`, DROP COLUMN `replied_at`, DROP COLUMN `admin_reply_img`, DROP COLUMN `closed_at`, DROP COLUMN `first_replied_at`');
        if (! $alsoWithoutTheSeven) {
            $db->statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` timestamp NOT NULL');
        }
        // the old names, and the old index names, as the 2023..2025 migrations left them
        $db->statement('ALTER TABLE `users` DROP INDEX `users_uid_unique`, DROP INDEX `users_firebase_uid_unique`');
        $db->statement('ALTER TABLE `users` CHANGE `uid` `uuid` varchar(255) DEFAULT NULL, CHANGE `firebase_uid` `firebase_uuid` char(36) DEFAULT NULL, CHANGE `is_first_login` `is_points_first` tinyint(1) DEFAULT 0');
        $db->statement('ALTER TABLE `users` ADD UNIQUE INDEX `users_uuid_unique` (`uuid`), ADD UNIQUE INDEX `users_firebase_uuid_unique` (`firebase_uuid`)');

        $db->table('users')->insert([
            ['name' => 'a', 'uuid' => '7001', 'firebase_uuid' => 'fb-a', 'is_points_first' => 1],
            ['name' => 'b', 'uuid' => '7002', 'firebase_uuid' => null, 'is_points_first' => 0],
        ]);
        $db->table('settings')->insert([['key' => 'about_us_ar', 'value' => 'عنا'], ['key' => 'privacy_policy_en', 'value' => 'privacy text']]);
        $db->table('pages')->insert(['name' => 'privacy', 'content' => '', 'created_at' => now(), 'updated_at' => now()]);
        $db->table('tickets')->insert([
            ['status' => 0, 'updated_at' => '2026-05-01 10:00:00', 'created_at' => '2026-05-01 09:00:00'],
            ['status' => 1, 'updated_at' => '2026-05-02 10:00:00', 'created_at' => '2026-05-02 09:00:00'],
        ]);
        $db->table('bans')->insert([
            ['user_type' => 0, 'expires_at' => '2020-01-01 00:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['user_type' => 0, 'expires_at' => '2099-01-01 00:00:00', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function migrateAll(string $connection = self::CONNECTION): void
    {
        $code = Artisan::call('migrate', ['--database' => $connection, '--force' => true]);
        $this->assertSame(0, $code, Artisan::output());
    }

    /** @return array<string, list<string>> table => its CREATE TABLE lines, the AUTO_INCREMENT counter out and the lines sorted (a column added later sits at the end) */
    private function shapes(string $connection, array $tables): array
    {
        $out = [];
        foreach ($tables as $table) {
            $row = (array) DB::connection($connection)->selectOne("SHOW CREATE TABLE `{$table}`");
            $sql = (string) array_values($row)[1];
            $lines = array_map(fn ($l) => rtrim(trim($l), ','), explode("\n", (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql)));
            array_shift($lines);
            $lines = array_map(fn ($l) => preg_replace('/^\) ENGINE/', 'ENGINE', $l), $lines);
            sort($lines);
            $out[$table] = $lines;
        }

        return $out;
    }

    /** the shape of the tables on a new install (baseline + every migration), built once per run on its own scratch database */
    private function reference(array $tables): array
    {
        if (self::$reference === null) {
            $this->scratch('ref', 'bridge_ref');
            $this->migrateAll('bridge_ref');
            self::$reference = $this->shapes('bridge_ref', $tables);
        }

        return self::$reference;
    }

    /** every migration file of the base was run, so the last one is in the table */
    private function assertEveryBaseMigrationRan(\Illuminate\Database\Connection $db): void
    {
        $ran = $db->table('migrations')->pluck('migration')->all();
        $files = array_map(fn ($f) => basename($f, '.php'), glob(base_path('database/migrations/*.php')));
        $this->assertSame([], array_values(array_diff($files, $ran)), 'migrations that did not run');
        $this->assertContains(basename(self::BRIDGE, '.php'), $ran);
    }

    private function assertTheShapedInstallEndsAsTheBaseline(\Illuminate\Database\Connection $db, array $tables): void
    {
        $this->assertEveryBaseMigrationRan($db);
        $this->assertSame($this->reference($tables), $this->shapes(self::CONNECTION, $tables), 'the bridged tables are not the baseline ones');

        // uid / firebase_uid / is_first_login: the values the install had are in the new columns
        $users = $db->table('users')->orderBy('id')->get(['uid', 'firebase_uid', 'is_first_login']);
        $this->assertSame(['7001', 'fb-a', 1], [$users[0]->uid, $users[0]->firebase_uid, (int) $users[0]->is_first_login]);
        $this->assertSame(['7002', null, 0], [$users[1]->uid, $users[1]->firebase_uid, (int) $users[1]->is_first_login]);

        // pages: the five system rows, the privacy one filled from its settings key
        $this->assertSame(['about', 'child-safety', 'delete-account', 'privacy', 'terms'], $db->table('pages')->where('is_system', 1)->orderBy('name')->pluck('name')->all());
        $this->assertSame('privacy text', $db->table('pages')->where('name', 'privacy')->value('content_en'));
        $this->assertSame('عنا', $db->table('pages')->where('name', 'about')->value('content'));

        // tickets: closed_at is taken from updated_at for the closed one only (the reply columns are dropped again by 2026_11_05, which holds no reply here)
        $this->assertSame(['2026-05-01 10:00:00', null], $db->table('tickets')->orderBy('id')->pluck('closed_at')->all());
        $this->assertSame(0, (int) $db->table('tickets')->where('is_guest', 1)->count());

        // bans: the one that ended long ago is marked told, the running one is not
        $this->assertSame([true, false], $db->table('bans')->orderBy('id')->pluck('expiry_notified_at')->map(fn ($v) => $v !== null)->all());
    }

    public function test_a_meow_shaped_install_migrates_to_the_last_migration_and_ends_as_the_baseline(): void
    {
        $db = $this->scratch('a5');
        $this->makeItMeowShaped($db, false);

        $default = $db->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['auth_email_codes', 'expires_at']);
        $this->assertNull($default->d, 'the shape under test has no default on expires_at');

        $this->migrateAll();

        $this->assertTheShapedInstallEndsAsTheBaseline($db, array_merge(self::FIVE, self::SEVEN, self::PATCHED));
    }

    public function test_an_install_without_the_five_the_seven_and_the_columns_migrates_to_the_last_migration(): void
    {
        $db = $this->scratch('a12');
        $this->makeItMeowShaped($db, true);

        $this->migrateAll();

        $this->assertTheShapedInstallEndsAsTheBaseline($db, array_merge(self::FIVE, self::SEVEN, self::PATCHED));
    }

    public function test_a_database_built_from_the_baseline_is_left_as_it_is_and_a_second_run_changes_nothing(): void
    {
        $db = $this->scratch('b');
        $all = array_map(fn ($r) => (string) array_values((array) $r)[0], $db->select('SHOW TABLES'));
        $before = $this->shapes(self::CONNECTION, $all);
        $rowsBefore = $db->table('users')->count();

        $default = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);
        try {
            foreach ([1, 2] as $_) {
                (require base_path(self::BRIDGE))->up();
                $this->assertSame($before, $this->shapes(self::CONNECTION, $all), 'the bridge changed a table of the baseline');
            }
        } finally {
            DB::setDefaultConnection($default);
        }

        $this->assertSame(count($all), count($db->select('SHOW TABLES')));
        $this->assertSame($rowsBefore, $db->table('users')->count());
        $this->assertSame(0, $db->table('pages')->count(), 'a baseline database has no page rows made by the bridge');
    }

    public function test_the_bridge_run_twice_on_a_shaped_install_leaves_what_the_first_run_left(): void
    {
        $db = $this->scratch('c');
        $this->makeItMeowShaped($db, true);

        $default = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);
        try {
            (require base_path(self::BRIDGE))->up();
            $tables = array_merge(self::FIVE, self::SEVEN, self::PATCHED);
            $first = $this->shapes(self::CONNECTION, $tables);
            $pages = $db->table('pages')->orderBy('id')->get()->toArray();
            $users = $db->table('users')->orderBy('id')->get()->toArray();
            (require base_path(self::BRIDGE))->up();
        } finally {
            DB::setDefaultConnection($default);
        }

        $this->assertSame($first, $this->shapes(self::CONNECTION, $tables));
        $this->assertEquals($pages, $db->table('pages')->orderBy('id')->get()->toArray());
        $this->assertEquals($users, $db->table('users')->orderBy('id')->get()->toArray());
    }

    private function runBridge(\Illuminate\Database\Connection $db): void
    {
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);
        try {
            (require base_path(self::BRIDGE))->up();
        } finally {
            DB::setDefaultConnection($default);
        }
    }

    /** the three coin-game views the way an old install has them: on users.uuid, the outer one over the two below */
    private function makeTheViews(\Illuminate\Database\Connection $db): void
    {
        $db->statement('CREATE SQL SECURITY INVOKER VIEW `coin_game_users_aggregated_current` AS SELECT u.id AS user_id, u.uuid AS user_uuid FROM users u');
        $db->statement('CREATE SQL SECURITY DEFINER VIEW `coin_game_users_aggregated_archive` AS SELECT u.id AS user_id, u.uuid AS user_uuid FROM users u');
        $db->statement('CREATE SQL SECURITY INVOKER VIEW `coin_game_users_aggregated` AS SELECT user_id, user_uuid FROM coin_game_users_aggregated_current UNION ALL SELECT user_id, user_uuid FROM coin_game_users_aggregated_archive');
    }

    public function test_the_views_on_uuid_answer_on_uid_after_the_bridge_and_keep_their_security_type(): void
    {
        $db = $this->scratch('views');
        $this->makeItMeowShaped($db, false);
        $this->makeTheViews($db);

        $this->runBridge($db);

        foreach (['coin_game_users_aggregated_current', 'coin_game_users_aggregated_archive', 'coin_game_users_aggregated'] as $view) {
            $rows = $db->table($view)->orderBy('user_uid')->pluck('user_uid')->all();
            $this->assertContains('7001', array_map('strval', $rows), $view);
        }
        $types = $db->table('information_schema.VIEWS')->where('TABLE_SCHEMA', $db->getDatabaseName())->pluck('SECURITY_TYPE', 'TABLE_NAME')->all();
        $this->assertSame('INVOKER', $types['coin_game_users_aggregated_current']);
        $this->assertSame('DEFINER', $types['coin_game_users_aggregated_archive']);
        $this->assertSame('INVOKER', $types['coin_game_users_aggregated']);
    }

    public function test_the_permission_and_menu_rows_named_after_uuid_are_renamed(): void
    {
        $db = $this->scratch('screens');
        $this->makeItMeowShaped($db, false);
        $db->table('admin_permissions')->insert(['name' => 'Users uuid', 'slug' => 'users.uuid', 'http_path' => '/users/uuid']);
        $db->table('admin_menu')->insert(['title' => 'Uuid list', 'icon' => 'x', 'uri' => 'users/uuid']);

        $this->runBridge($db);

        $permission = $db->table('admin_permissions')->where('http_path', 'like', '%users%')->first();
        $this->assertSame(['users.uid', '/users/uid', 'Users uid'], [$permission->slug, $permission->http_path, $permission->name]);
        $this->assertSame('users/uid', $db->table('admin_menu')->where('title', 'UID list')->value('uri'));
    }

    public function test_first_replied_at_is_taken_from_replied_at_when_replied_at_was_already_there(): void
    {
        $db = $this->scratch('replied');
        $db->statement('ALTER TABLE `tickets` DROP COLUMN `first_replied_at`');
        $db->table('tickets')->insert(['status' => 1, 'replied_at' => '2026-06-01 12:00:00', 'updated_at' => '2026-06-02 12:00:00']);

        $this->runBridge($db);

        $this->assertSame('2026-06-01 12:00:00', $db->table('tickets')->value('first_replied_at'));
    }

    public function test_the_bridge_keeps_the_rows_of_a_table_that_exists(): void
    {
        $db = $this->scratch('rows');
        $this->makeItMeowShaped($db, false);
        $db->table('translation_keys')->insert(['key_text' => 'hello', 'key_hash' => str_repeat('a', 40)]);
        $db->table('user_notification_prefs')->insert(['user_id' => 1, 'type_key' => 'x']);

        $this->runBridge($db);
        $this->runBridge($db);

        $this->assertSame(1, $db->table('translation_keys')->count());
        $this->assertSame(1, $db->table('user_notification_prefs')->count());
    }

    public function test_expires_at_gets_its_default_only_when_it_has_none(): void
    {
        $db = $this->scratch('expires');
        $default = fn () => $db->selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT d, EXTRA e FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['auth_email_codes', 'expires_at']);

        // the shape 2026_11_11_000700 leaves: a default and no ON UPDATE. The bridge must not put ON UPDATE back.
        $db->statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP');
        $this->runBridge($db);
        $this->assertStringNotContainsStringIgnoringCase('on update', (string) $default()->e);

        // no default at all: it gets the baseline's
        $db->statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` timestamp NOT NULL');
        $this->assertNull($default()->d);
        $this->runBridge($db);
        $this->assertNotNull($default()->d);
    }

    public function test_users_name_index_is_added_where_missing_and_left_where_present(): void
    {
        $db = $this->scratch('nameidx');
        $index = fn () => $db->select('SHOW INDEX FROM `users` WHERE Key_name = ?', ['users_name_index']);
        $this->assertCount(1, $index());

        $this->runBridge($db);
        $this->assertCount(1, $index());

        $db->statement('ALTER TABLE `users` DROP INDEX `users_name_index`');
        $this->runBridge($db);
        $this->assertCount(1, $index());
    }
}
