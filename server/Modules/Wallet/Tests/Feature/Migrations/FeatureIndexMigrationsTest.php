<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\Migrations;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The base must migrate alone with every module off, so the base migrations guard the indexes they used to put on a
 * FEATURE's table (hasTable / hasColumn), and each module that owns such a table creates those indexes itself
 * (Modules/<X>/Database/Migrations/2026_10_19_000100_*, each self-contained: --migrate-first runs migrations without the application code). This proves the module side on a scratch copy of the real structure:
 * with the indexes dropped the migration puts back exactly the definition the full schema has, a second run changes nothing,
 * an index that is there is left alone, and a module whose tables are absent is skipped without a word.
 */
final class FeatureIndexMigrationsTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    private const CONNECTION = 'feature_index_scratch';

    /** module => migration file => table => [index => columns] : the definitions the full schema carries today */
    private const EXPECTED = [
        'LuckyBox' => [
            // the two venue indexes keep their old names but sit on venue_id since 1.2.0 renamed box_uses.room_id (2026_11_07): a copy of today's table has no room_id for the 2026_10_19 migration to index, and on a fresh install it creates them before the rename
            'box_uses' => ['idx_lucky_flag' => ['not_used_num', 'end_at']],
            'pick_box_lists' => ['idx_user_pick' => ['user_id', 'box_user_id']],
            'user_box_gifts' => ['user_box_gifts_box_uses_id_user_id_index' => ['box_uses_id', 'user_id']],
        ],
        'Chat' => [
            'chat_messages' => ['idx_chatroom_status' => ['chat_room_id', 'status'], 'idx_room_user_status' => ['chat_room_id', 'user_id', 'status'], 'idx_status' => ['status'], 'idx_room_created' => ['chat_room_id', 'created_at']],
            'chat_rooms' => ['idx_user_rooms' => ['user_id', 'user_id2']],
            'users' => ['idx_users_online_lastseen' => ['online', 'last_seen_at'], 'idx_last_seen' => ['last_seen_at', 'online']],
        ],
        'RoomBoom' => ['room_boom_gifts' => ['idx_rbg_created_at' => ['created_at']]],
        'AgencyApp' => ['user_diamond_logs' => ['idx_udl_created_at' => ['created_at'], 'idx_udl_type' => ['type'], 'idx_udl_user_created' => ['user_id', 'created_at']]],
    ];

    private string $reference;

    private string $scratch;

    private string $previousDefault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['box_uses', 'pick_box_lists', 'user_box_gifts', 'chat_messages', 'chat_rooms', 'room_boom_gifts', 'user_diamond_logs', 'packs']);
        $this->reference = DB::connection()->getDatabaseName();
        $this->scratch = $this->reference . '_fidx_' . bin2hex(random_bytes(3));
        DB::statement("CREATE DATABASE `{$this->scratch}`");
        Config::set('database.connections.' . self::CONNECTION, array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch]));
        $this->previousDefault = config('database.default');
    }

    protected function tearDown(): void
    {
        $this->switchTo($this->previousDefault);
        DB::purge(self::CONNECTION);
        DB::statement("DROP DATABASE IF EXISTS `{$this->scratch}`");
        parent::tearDown();
    }

    /** the real structure of these tables, without data, in the scratch schema */
    private function copyTables(array $tables): void
    {
        foreach ($tables as $t) {
            DB::statement("CREATE TABLE `{$this->scratch}`.`{$t}` LIKE `{$this->reference}`.`{$t}`");
        }
    }

    private function indexes(string $table): array
    {
        $rows = DB::connection(self::CONNECTION)->select('SELECT INDEX_NAME AS n, COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX', [$table]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->n][] = $r->c;
        }

        return $out;
    }

    private function dropIndexes(string $table, array $names): void
    {
        foreach ($names as $name) {
            if (isset($this->indexes($table)[$name])) {
                DB::connection(self::CONNECTION)->statement("ALTER TABLE `{$table}` DROP INDEX `{$name}`");
            }
        }
    }

    private function runModuleMigration(string $module): void
    {
        $file = glob(base_path("Modules/{$module}/Database/Migrations/2026_10_19_000100_*.php"));
        $this->assertCount(1, $file, "{$module} has its index migration");
        $this->switchTo(self::CONNECTION);
        try {
            (require $file[0])->up();
        } finally {
            $this->switchTo($this->previousDefault);
        }
    }

    /** @return array<string, array{0: string}> */
    public static function modules(): array
    {
        return array_combine(array_keys(self::EXPECTED), array_map(fn ($m) => [$m], array_keys(self::EXPECTED)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modules')]
    public function test_the_module_puts_back_exactly_the_indexes_the_full_schema_has(string $module): void
    {
        $this->copyTables(array_keys(self::EXPECTED[$module]));
        foreach (self::EXPECTED[$module] as $table => $indexes) {
            $this->dropIndexes($table, array_keys($indexes));
            foreach ($indexes as $name => $_) {
                $this->assertArrayNotHasKey($name, $this->indexes($table), "precondition: {$table}.{$name} is gone");
            }
        }

        $this->runModuleMigration($module);

        foreach (self::EXPECTED[$module] as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                $this->assertSame($columns, $this->indexes($table)[$name] ?? null, "{$table}.{$name}");
            }
        }
        $after = array_map(fn ($t) => $this->indexes($t), array_keys(self::EXPECTED[$module]));

        $this->runModuleMigration($module);

        $this->assertSame($after, array_map(fn ($t) => $this->indexes($t), array_keys(self::EXPECTED[$module])), 'a second run changes nothing');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('modules')]
    public function test_a_module_whose_tables_are_absent_is_skipped_quietly(string $module): void
    {
        $this->runModuleMigration($module);

        $this->assertSame([], DB::connection(self::CONNECTION)->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'nothing was created');
    }

    public function test_an_index_that_is_already_there_is_left_alone_even_if_it_is_not_the_one_we_would_make(): void
    {
        $this->copyTables(['room_boom_gifts']);
        $this->dropIndexes('room_boom_gifts', ['idx_rbg_created_at']);
        DB::connection(self::CONNECTION)->statement('ALTER TABLE room_boom_gifts ADD INDEX idx_rbg_created_at (id)');

        $this->runModuleMigration('RoomBoom');

        $this->assertSame(['id'], $this->indexes('room_boom_gifts')['idx_rbg_created_at'], 'the existing index keeps its own definition');
    }

    public function test_a_missing_column_skips_that_index_only(): void
    {
        $this->copyTables(['users']);
        $this->dropIndexes('users', ['idx_users_online_lastseen', 'idx_last_seen']);
        DB::connection(self::CONNECTION)->statement('ALTER TABLE users DROP COLUMN online');

        $this->runModuleMigration('Chat');

        $this->assertArrayNotHasKey('idx_users_online_lastseen', $this->indexes('users'));
        $this->assertArrayNotHasKey('idx_last_seen', $this->indexes('users'));
    }

    /** migration => [base tables it touches, base indexes it must still create] */
    private const BASE_MIGRATIONS = [
        '2025_05_06_134100_add_indexes_to_optimize_queries' => [['packs', 'gift_logs'], ['packs' => ['idx_packs_user_id'], 'gift_logs' => ['idx_gift_logs_receiver_id']]],
        '2026_04_21_000004_add_missing_indexes_for_admin_grid' => [['users'], ['users' => ['idx_device_token']]],
        '2026_04_28_100000_fix_missing_and_duplicate_indexes' => [['users', 'official_messages', 'packs', 'gift_logs', 'live_times'], ['official_messages' => ['idx_om_user_type_date'], 'live_times' => ['idx_lt_uid_start']]],
        '2026_05_06_050954_add_performance_indexes_for_chat_and_api' => [['users'], []],
    ];

    /** @return array<string, array{0: string}> */
    public static function baseMigrations(): array
    {
        return array_combine(array_keys(self::BASE_MIGRATIONS), array_map(fn ($m) => [$m], array_keys(self::BASE_MIGRATIONS)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('baseMigrations')]
    public function test_a_base_migration_runs_when_no_feature_table_or_column_exists_and_still_creates_its_base_indexes(string $migration): void
    {
        [$tables, $mustHave] = self::BASE_MIGRATIONS[$migration];
        $this->copyTables($tables);
        foreach ($tables as $t) {
            foreach (array_keys($this->indexes($t)) as $name) {
                if ($name !== 'PRIMARY') {
                    DB::connection(self::CONNECTION)->statement("ALTER TABLE `{$t}` DROP INDEX `{$name}`");
                }
            }
        }
        if (in_array('users', $tables, true)) {
            DB::connection(self::CONNECTION)->statement('ALTER TABLE users DROP COLUMN online');   // the chat feature's column
        }

        $this->switchTo(self::CONNECTION);
        try {
            (new \ReflectionMethod(app('migrator'), 'resolvePath'))->invoke(app('migrator'), glob(base_path("Modules/*/Database/Replays/{$migration}.php"))[0])->up();
        } finally {
            $this->switchTo($this->previousDefault);
        }

        foreach ($mustHave as $table => $names) {
            foreach ($names as $name) {
                $this->assertArrayHasKey($name, $this->indexes($table), "{$table}.{$name}: the base part of {$migration} is unchanged");
            }
        }
        $feature = array_map(fn ($r) => $r->TABLE_NAME, DB::connection(self::CONNECTION)->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'));
        $this->assertSame([], array_values(array_diff($feature, $tables)), 'no feature table was created by it');
        if (in_array('users', $tables, true)) {
            $this->assertArrayNotHasKey('idx_last_seen', $this->indexes('users'));
            $this->assertArrayNotHasKey('idx_users_online_lastseen', $this->indexes('users'));
        }
    }

    /** the Schema facade keeps the builder it first resolved: forget it when the default connection changes */
    private function switchTo(string $connection): void
    {
        DB::setDefaultConnection($connection);
        Schema::clearResolvedInstance('db.schema');
    }
}
