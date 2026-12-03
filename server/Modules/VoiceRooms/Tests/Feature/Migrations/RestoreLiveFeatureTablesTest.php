<?php

namespace Modules\VoiceRooms\Tests\Feature\Migrations;

use Tests\Feature\Migrations\LuckyGiftValueIsBigintTest;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Covers database/migrations/2026_09_16_120000_restore_live_feature_tables.php
 *
 * The 2026-09-14 cleanup dropped 43 tables straight out of the demo database
 * with hand-written SQL. Sixteen of them back live features, and are rebuilt by
 * the migration under test. Two properties have to hold at once:
 *
 *   on demo   - a schema missing all sixteen must come out of the migration
 *               with the same structure the four clients carry;
 *   on those  - a schema that already has them must come out untouched, with
 *     four     no error and no DDL, because the migration ships to them too.
 *
 * Both are exercised against a throwaway database created in setUp and dropped
 * in tearDown, the same isolation LuckyGiftValueIsBigintTest uses: the shared
 * test schema is only ever read from. Reading it is the point - it is the
 * reference. Its copy of the sixteen tables was built by the original
 * migrations, so "new migration == shared schema" is the assertion that the
 * rebuild is faithful. That the shared schema in turn matches production was
 * measured read-only against a client on 2026-09-16: 195 information_schema rows
 * (columns, index parts, foreign keys) on each side, identical once the two
 * spellings of the same thing are folded together - MariaDB's int(11)/
 * bigint(20) display widths, its longtext-backed JSON, its RESTRICT where
 * MySQL 8 prints NO ACTION, and the implicit CURRENT_TIMESTAMP it still puts
 * on the first NOT NULL timestamp of a table.
 *
 * Comparisons here run inside one server, so no such folding is needed: the
 * two schemas are compared through SHOW CREATE TABLE, word for word except the charset / collation words.
 */
#[Group('needs:RoomTarget')]
class RestoreLiveFeatureTablesTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    private const CONNECTION = 'restore_live_feature_tables_test';

    private const MIGRATION = '2026_09_16_120000_restore_live_feature_tables';

    /**
     * Migrations dated after MIGRATION that alter columns of the sixteen. The
     * reference schema has been through them, so a faithful rebuild is
     * "restore migration, then these" - the order a new client's migrate runs.
     * MIGRATION itself stays as it shipped: editing a published migration
     * would change nothing on the hosts that already ran it.
     */
    private const LATER_ALTERATIONS = [
        '2026_09_30_110000_convert_s12_phase2_resolved_double_columns',
        '2026_10_01_050000_convert_s12_silver_domain_double_columns_to_bigint',
        '2026_10_09_160000_widen_duration_columns_to_int', // package_rewards.expire TINYINT -> INT UNSIGNED (#732)
        '2026_11_16_130000_widen_room_target_coins_to_bigint', // room_targets.coins and .usd INT -> BIGINT
    ];

    /** Creation order. Parents first; down() must be the exact reverse. */
    private const TABLES = [
        'charge_winners',
        'user_payment_withdraws',
        'user_payment_withdraw_fields',
        'kick_records',
        'room_targets',
        'super_package_rewards',
        'package_rewards',
        'game_sessions',
        'streaming_room_sessions',
        'streaming_participant_sessions',
        'streaming_tracks',
        'streaming_analytics',
        'user_presence_sessions',
    ];

    /**
     * Tables of the sixteen that a LATER migration drops on purpose (the dead-table clean-up: no reader and no writer anywhere). The restore
     * still builds them for a host that is missing them, so the rebuild is checked for them; but the reference schema has no copy left to
     * compare with, and the migrations that drop them are not 'alterations' of them.
     */
    private const DROPPED_LATER = ['game_sessions'];

    /** the migrations that do the dropping: they name the sixteen (and the tables around them) to remove them, not to alter them */
    private const THE_DROPS = ['2026_10_21_100000_drop_the_dead_silver_histories_table', '2026_10_23_130000_drop_the_dead_leftover_tables', '2026_11_15_100000_drop_the_restored_tables_their_owners_retired'];

    /**
     * Tables the sixteen point at but do not own. Cloned structure-only into
     * the scratch schema so the foreign keys have something to bind to;
     * CREATE TABLE ... LIKE copies no foreign keys, so nothing cascades.
     */
    private const PARENTS = [
        'users',
        'rooms',
        'payment_withdraw_types',
        'payment_withdraw_fields',
    ];

    private string $reference;

    private string $scratch;

    private string $previousDefault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('PaymentGateways');

        $this->previousDefault = config('database.default');
        $base = config('database.connections.' . $this->previousDefault);
        $this->reference = DB::getDatabaseName();
        $this->scratch = 'meow_restore_probe_' . bin2hex(random_bytes(4));

        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        foreach (self::PARENTS as $parent) {
            DB::statement('CREATE TABLE `' . $this->scratch . '`.`' . $parent . '` LIKE `' . $this->reference . '`.`' . $parent . '`');
        }

        config([
            'database.connections.' . self::CONNECTION => array_merge($base, ['database' => $this->scratch]),
            'database.default' => self::CONNECTION,
        ]);
    }

    protected function tearDown(): void
    {
        config(['database.default' => $this->previousDefault]);

        DB::purge(self::CONNECTION);
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');

        parent::tearDown();
    }

    public function test_the_reference_schema_still_has_all_sixteen(): void
    {
        $this->requireFeatures('RoomTarget');

        // If this fails the rest proves nothing: there is no reference left.
        foreach (array_diff(self::TABLES, self::DROPPED_LATER) as $table) {
            $this->assertTrue(
                $this->existsIn($this->reference, $table),
                $table . ' is missing from the test schema; restore it before trusting this suite.'
            );
        }
    }

    public function test_a_schema_missing_all_sixteen_gets_them_back_exactly(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertFalse($this->existsIn($this->scratch, $table));
        }

        $this->migration()->up();

        foreach (self::LATER_ALTERATIONS as $later) {
            (require $this->path($later))->up();
        }

        foreach (self::TABLES as $table) {
            if (in_array($table, self::DROPPED_LATER, true)) {
                continue;
            }

            $this->assertTrue($this->existsIn($this->scratch, $table), $table . ' was not created.');

            $this->assertSame(
                $this->fingerprint($this->reference, $table),
                $this->fingerprint($this->scratch, $table),
                $table . ' was rebuilt with a different structure than the live hosts carry.'
            );
        }
    }

    public function test_no_unlisted_later_migration_touches_the_sixteen(): void
    {
        // A migration newer than MIGRATION that alters one of the sixteen makes
        // the reference diverge from a bare rebuild. It must be added to
        // LATER_ALTERATIONS, or the exact-rebuild test above fails for it.
        $files = array_merge(glob(base_path('Modules/VoiceRooms/Database/Replays/*.php')), glob(base_path('Modules/*/Database/Migrations/*.php')));
        sort($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');

            if (strcmp($name, self::MIGRATION) <= 0 || in_array($name, self::LATER_ALTERATIONS, true) || in_array($name, self::THE_DROPS, true)) {
                continue;
            }

            $source = file_get_contents($file);

            foreach (array_diff(self::TABLES, self::DROPPED_LATER) as $table) {
                $this->assertDoesNotMatchRegularExpression(
                    "/['\"`]" . preg_quote($table, '/') . "['\"`]/",
                    $source,
                    $name . ' mentions ' . $table . ' but is not in LATER_ALTERATIONS.'
                );
            }
        }
    }

    public function test_running_it_twice_in_a_row_changes_nothing(): void
    {
        $this->migration()->up();
        $after = $this->fingerprintAll($this->scratch);

        $this->migration()->up();

        $this->assertSame($after, $this->fingerprintAll($this->scratch), 'The second run emitted DDL.');
    }

    public function test_it_leaves_an_existing_table_alone(): void
    {
        // This is the four clients' case, in its sharpest form: a table with
        // the right name and a shape the migration would never write. Surviving
        // untouched is the only proof that hasTable() skipped it rather than
        // the CREATE happening to be identical.
        DB::statement('CREATE TABLE `room_targets` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, `unrelated` VARCHAR(8) NULL) ENGINE=InnoDB');
        $before = $this->fingerprint($this->scratch, 'room_targets');

        $this->migration()->up();

        $this->assertSame($before, $this->fingerprint($this->scratch, 'room_targets'));
    }

    /** the tables down() drops: the rooms' own. The ones of other features (silvers, the wallet, the payments, ...) are restored while their owner is installed and are not this migration's to drop */

    /** @return list<string> the tables the migration's down() names, in the order it names them (read from the file, not copied) */
    private function droppedByDown(): array
    {
        $source = (string) file_get_contents($this->path(self::MIGRATION));
        $down = substr($source, (int) strpos($source, 'public function down()'));
        preg_match_all("/Schema::dropIfExists\('([a-z_]+)'\)/", $down, $m);

        return $m[1];
    }

    public function test_down_drops_the_rooms_own_tables_and_nothing_else(): void
    {
        $dropped = $this->droppedByDown();
        $this->assertNotEmpty($dropped, 'down() drops something');
        $this->assertSame([], array_values(array_intersect($dropped, array_keys($this->owners()))), 'down() must not drop a table another feature owns');
        $this->migration()->up();
        $existedAfterUp = array_filter(self::TABLES, fn ($t) => $this->existsIn($this->scratch, $t));

        // Reverse dependency order, or InnoDB refuses the parent drops.
        $this->migration()->down();

        foreach ($dropped as $table) {
            $this->assertFalse($this->existsIn($this->scratch, $table), $table . ' survived down().');
        }

        foreach (array_diff($existedAfterUp, $dropped) as $table) {
            $this->assertTrue($this->existsIn($this->scratch, $table), $table . ' belongs to another feature (or to the base): down() must leave it.');
        }

        foreach (self::PARENTS as $parent) {
            $this->assertTrue($this->existsIn($this->scratch, $parent), $parent . ' is not this migration\'s to drop.');
        }
    }

    /** @return array<string,string> table => owner module, read from the migration's OWNERS table */
    private function owners(): array
    {
        $source = (string) file_get_contents($this->path(self::MIGRATION));
        preg_match('/private const OWNERS = \[(.*?)\];/s', $source, $block);
        preg_match_all("/'([a-z_]+)' => '([A-Za-z0-9]+)'/", $block[1] ?? '', $m);

        return array_combine($m[1], $m[2]);
    }

    public function test_a_table_whose_owner_feature_is_not_installed_is_not_planted(): void
    {
        $this->assertSame('WalletSilver', $this->owners()['silvers'] ?? null, 'silvers is the silver add-on\'s table');

        // the add-on is switched off, every other owner is on: the rooms feature installed on such a server must not plant the add-on's tables
        \Nwidart\Modules\Facades\Module::partialMock()->shouldReceive('isEnabled')->andReturnUsing(fn ($name) => $name !== 'WalletSilver');

        $this->migration()->up();

        $this->assertFalse($this->existsIn($this->scratch, 'silvers'), 'silvers was planted while WalletSilver is off');
        $this->assertFalse($this->existsIn($this->scratch, 'silver_histories'), 'silver_histories was planted while WalletSilver is off');
        $this->assertTrue($this->existsIn($this->scratch, 'charge_winners'), 'an owner that is installed (the wallet) still gets its table');
        $this->assertTrue($this->existsIn($this->scratch, 'kick_records'), 'the rooms\' own table is always restored');
    }

    public function test_an_owner_module_that_is_gone_from_disk_does_not_stop_the_install(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/WalletSilver'), 'the silver add-on is removed: its folder is not on disk');

        // no mock of isEnabled: for a module that does not exist it throws "Module [WalletSilver] does not exist!"
        $this->migration()->up();

        $this->assertFalse($this->existsIn($this->scratch, 'silvers'), 'silvers was planted for a removed currency');
        $this->assertTrue($this->existsIn($this->scratch, 'kick_records'), 'the rooms\' own table is restored');
    }

    public function test_down_is_repeatable_and_survives_a_full_round_trip(): void
    {
        $this->migration()->down();
        $this->migration()->down();

        $this->migration()->up();
        $first = $this->fingerprintAll($this->scratch);

        $this->migration()->down();
        $this->migration()->up();

        $this->assertSame($first, $this->fingerprintAll($this->scratch));
    }

    public function test_every_table_is_behind_a_missing_guard(): void
    {
        // The migration ships to four hosts that already have all sixteen. An unguarded Schema::create there is a hard failure mid-deploy;
        // missing() is "no such table AND (the table is the rooms' own OR its owner feature is installed)".
        $source = file_get_contents($this->path(self::MIGRATION));
        $dropped = $this->droppedByDown();

        foreach (self::TABLES as $table) {
            $this->assertSame(1, substr_count($source, "Schema::create('" . $table . "'"), $table . ' must be created exactly once.');
            $this->assertSame(1, substr_count($source, "\$this->missing('" . $table . "')"), $table . ' must be guarded by exactly one missing() check.');
            $this->assertSame(
                in_array($table, $dropped, true) ? 1 : 0,
                substr_count($source, "Schema::dropIfExists('" . $table . "')"),
                $table . (in_array($table, $dropped, true) ? ' must be dropped exactly once by down().' : ' belongs to another feature: down() must not drop it.')
            );
        }

        $created = $this->orderOf($source, "Schema::create('%s'");
        
        $this->assertSame(self::TABLES, $created, 'Creation order no longer puts parents first.');
        $this->assertSame(array_values(array_intersect(array_reverse(self::TABLES), $dropped)), $dropped, 'down() must drop in the exact reverse order of creation.');
    }
    private function migration(): Migration
    {
        return require $this->path(self::MIGRATION);
    }

    private function existsIn(string $schema, string $table): bool
    {
        // SHOW TABLES over information_schema.TABLES on purpose: MariaDB fills
        // that view by opening every table in the server, which turned this
        // file into a twelve-minute test.
        return DB::select('SHOW TABLES FROM `' . $schema . '` LIKE ' . $this->quoted($table)) !== [];
    }

    /**
     * The whole structure of one table - columns, indexes, foreign keys and
     * table options - in the server's own words. Both schemas live on the same
     * server, so the two strings are directly comparable; only the row counter
     * has to go, because the reference schema may hold data and the scratch
     * one never does.
     */
    private function fingerprint(string $schema, string $table): string
    {
        $row = DB::selectOne('SHOW CREATE TABLE `' . $schema . '`.`' . $table . '`');

        $sql = preg_replace('/ AUTO_INCREMENT=\d+/', '', ((array) $row)['Create Table']);

        // The reference database and the scratch one may have different default collations (the test server's database is not created the way
        // this one is, and MariaDB / MySQL print the collation words of a column or table only when they differ from the default). The structure
        // - columns, types, indexes, foreign keys - is what is compared, so the charset / collation words are taken out of both sides.
        return preg_replace('/ (COLLATE|CHARSET|CHARACTER SET)[= ][A-Za-z0-9_]+/', '', $sql);
    }

    private function fingerprintAll(string $schema): string
    {
        $all = [];

        foreach (self::TABLES as $table) {
            $all[$table] = $this->existsIn($schema, $table) ? $this->fingerprint($schema, $table) : null;
        }

        return json_encode($all);
    }

    private function quoted(string $value): string
    {
        return DB::connection()->getPdo()->quote($value);
    }

    /** The listed tables, in the order the given statement mentions them. */
    private function orderOf(string $source, string $statement): array
    {
        $positions = [];

        foreach (self::TABLES as $table) {
            $positions[$table] = strpos($source, sprintf($statement, $table));
        }

        asort($positions);

        return array_keys($positions);
    }

    /** a migration by name, wherever it lives (the base's folder or the folder of the feature that took it over) */
    private function path(string $name): string
    {
        $found = array_merge(glob(base_path('Modules/VoiceRooms/Database/Replays/' . $name . '.php')), glob(base_path('Modules/*/Database/Migrations/' . $name . '.php')));
        // the restore migration itself is the rooms' own file; the later alterations are other features' and are found wherever they live
        $this->assertNotEmpty($found, $name . ' is in no migrations folder');

        return $found[0];
    }
}
