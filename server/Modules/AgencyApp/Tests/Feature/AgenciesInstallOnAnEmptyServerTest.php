<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A buyer installs `agencies` (and then `bd`) for the first time: the REAL `feature:install <slug> --apply --no-interaction`
 * runs on a server that never had the feature.
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the feature's own, no row of its
 * own), the artisan command runs against it with the module switched off in a throw-away modules_statuses.json, and what the
 * buyer is promised is read back from that database: exit code 0 (the installer's destructive-migration check lets the
 * module's own old migrations through), the tables, every migration marked Ran, a CLOSED switch.
 *
 * The installer trusts those old migrations only for the signed build of the module, so this test also fails when the module
 * was changed and not signed again: sign it (feature:catalogue <slug> --sign) before reading a red here as a real fault.
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class AgenciesInstallOnAnEmptyServerTest extends TestCase
{
    private string $scratch;

    private string $source;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_ci';
        $this->dir = sys_get_temp_dir() . '/agencies-install-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->rm($this->dir);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function quoted(array $values): string
    {
        return "'" . implode("','", array_map(fn ($v) => str_replace("'", "''", (string) $v), $values)) . "'";
    }

    /** @return array<string, mixed> */
    private function manifest(string $module): array
    {
        return json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
    }

    /** @return list<string> */
    private function migrationNames(string $module): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    /** the base as a server that never had the module: structure of everything, rows of the few tables the commands read */
    private function buildTheEmptyServer(string $module, string $slug, array $ownTables, bool $keepMenu): void
    {
        $manifest = $this->manifest($module);
        $manifestTables = array_values($manifest['slots']['data']['tables']);
        $permissions = array_column($manifest['slots']['panel_permissions'] ?? [], 'key');
        $leaves = [];
        $titles = [];
        foreach ($manifest['slots']['panel_menu'] ?? [] as $section) {
            $titles[] = (string) $section['title'];
            foreach ($section['children'] ?? [] as $child) {
                $leaves[] = (string) $child['uri'];
            }
        }

        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, $manifestTables, true) || in_array($table, $ownTables, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = $this->quoted($this->migrationNames($module));
        $perm = $this->quoted($permissions ?: ['-']);
        $menu = $keepMenu
            ? '1=1'
            : '(uri IS NULL AND title NOT IN (' . $this->quoted($titles) . ')) OR (uri IS NOT NULL AND uri NOT IN (' . $this->quoted($leaves ?: ['-']) . '))';
        foreach ([
            'migrations' => "migration NOT IN ({$mine})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => $menu,
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug <> '{$slug}'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        // the test database already ran agencies: the columns the module adds to `users` are not there on a server that never had it
        if ($module === 'AgencyApp') {
            foreach (['agency_id', 'today_days', 'monthly_days', 'total_days', 'appear_charger_agency', 'join_agency_date', 'exchange_diamonds'] as $col) {
                if (DB::getSchemaBuilder()->hasColumn('users', $col)) {
                    DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `{$col}`");
                }
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.ci' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('ci');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            [$module => false]
        )));
    }

    /** @return array{0:int,1:string} exit code and the output, against the scratch server */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 900);
        $p->setInput('');
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function hasTable(string $table): bool
    {
        return DB::connection('ci')->getSchemaBuilder()->hasTable($table);
    }

    /** @param list<string> $tables the tables the module's migrations create and keep */
    private function installOnAnEmptyServer(string $module, string $slug, array $tables, array $ownExtraTables, bool $keepMenu, ?callable $beforeInstall = null): void
    {
        $this->buildTheEmptyServer($module, $slug, array_merge($tables, $ownExtraTables), $keepMenu);
        $c = DB::connection('ci');
        if ($beforeInstall !== null) {
            $beforeInstall($c);
        }
        $names = $this->migrationNames($module);

        foreach ($tables as $t) {
            $this->assertFalse($this->hasTable($t), "the server really is empty of {$t}");
        }
        $this->assertSame(0, $c->table('migrations')->whereIn('migration', $names)->count());

        [$code, $out] = $this->runArtisan(['feature:install', $slug, '--no-interaction']);
        $this->assertSame(0, $code, $out);
        foreach ($names as $n) {
            $this->assertMatchesRegularExpression('/migrate ' . preg_quote($n, '/') . '\s*$/m', $out, "{$n} is listed: " . $out);
        }
        $this->assertFalse($this->hasTable($tables[0]), 'a dry-run creates nothing');

        // --apply with no terminal refuses unless forced (base 8742401489: an install never waits for an answer nobody can give)
        [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force', '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('destructive migration', $out);
        $this->assertMatchesRegularExpression('/installed: [a-z_, ]*' . $slug . '/', $out, $out);

        foreach ($tables as $t) {
            $this->assertTrue($this->hasTable($t), "the install created {$t}");
        }
        $this->assertSame(count($names), $c->table('migrations')->whereIn('migration', $names)->count(), 'every migration is marked Ran');
        $this->assertSame(1, $c->table('app_features')->where('slug', $slug)->count());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', $slug)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module]);
    }

    private const AGENCY_TABLES = [
        'agencies', 'targets', 'user_target', 'agency_join_requests', 'users_joined_agencies', 'time_logs', 'remaining_diamonds',
        'agency_wallets', 'agency_wallet_logs', 'exchanges', 'user_diamond_logs', 'target_generations',
    ];

    /**
     * the module's own backup tables: its migrations create them and a later one drops them, so a server that never had the module has none.
     * A test database that ran such a migration again (AgencyWalletWiringTest) may keep one, and a clone that copied it saw it "disappear"
     */
    private const AGENCY_OWN_BACKUPS = ['targets_dead_columns_backup_20261103', 'agency_wallet_balance_backup_2026_08_31'];

    private function assertAgenciesHaveTheirCoins(): void
    {
        $col = DB::connection('ci')->selectOne("SHOW COLUMNS FROM `agencies` LIKE 'coins'");
        $this->assertNotNull($col, 'agencies.coins exists');
        $this->assertStringContainsString('bigint', strtolower((string) $col->Type));
        $this->assertStringContainsString('unsigned', strtolower((string) $col->Type));
        $this->assertSame('0', (string) $col->Default);
        $this->assertSame('NO', $col->Null);
    }

    public function test_the_first_install_of_agencies_on_an_empty_server_passes_and_leaves_it_closed(): void
    {
        $this->installOnAnEmptyServer('AgencyApp', 'agencies', self::AGENCY_TABLES, self::AGENCY_OWN_BACKUPS, false);

        $c = DB::connection('ci');
        $this->assertFalse($c->getSchemaBuilder()->hasColumn('targets', 'gold'), 'the dead silver column is gone from the new table');
        $this->assertAgenciesHaveTheirCoins();
    }

    /**
     * A server whose users already carry the agencies' columns from the old single app, with no line of the migrations that add them
     * (appgo-test 11-14: 1060 Duplicate column 'exchange_diamonds', the whole install refused; Meow Live and the clients are the same): the
     * install passes, every migration is marked Ran, and what the columns hold stays.
     */
    public function test_agencies_install_on_a_server_whose_users_already_carry_the_columns(): void
    {
        $legacy = [
            'agency_id' => 'INT UNSIGNED NULL DEFAULT 0',
            'today_days' => 'SMALLINT NOT NULL DEFAULT 0',
            'monthly_days' => 'SMALLINT NOT NULL DEFAULT 0',
            'total_days' => 'SMALLINT NOT NULL DEFAULT 0',
            'join_agency_date' => 'VARCHAR(255) NULL',
            'exchange_diamonds' => 'DOUBLE NOT NULL DEFAULT 0',
        ];
        $userId = 0;
        $this->installOnAnEmptyServer('AgencyApp', 'agencies', self::AGENCY_TABLES, self::AGENCY_OWN_BACKUPS, false, function ($c) use ($legacy, &$userId) {
            foreach ($legacy as $column => $type) {
                $c->statement("ALTER TABLE `users` ADD COLUMN `{$column}` {$type}");
            }
            $userId = (int) $c->table('users')->insertGetId([
                'name' => 'QA-LEGACY', 'email' => 'qa-legacy-' . uniqid() . '@example.test', 'today_days' => 3, 'monthly_days' => 9,
                'total_days' => 40, 'join_agency_date' => '2025-01-01', 'exchange_diamonds' => 1234,
            ]);
        });

        $row = (array) DB::connection('ci')->table('users')->where('id', $userId)->first();
        $this->assertSame(['3', '9', '40', '2025-01-01', '1234'], array_map('strval', [$row['today_days'], $row['monthly_days'], $row['total_days'], $row['join_agency_date'], $row['exchange_diamonds']]), 'what the columns held stays');
        $type = DB::connection('ci')->selectOne("SHOW COLUMNS FROM `users` LIKE 'exchange_diamonds'");
        $this->assertStringContainsString('bigint', strtolower((string) $type->Type), 'the converge migration still makes it a whole number');
    }

    /**
     * Some of the columns only, of other types (Adam 11-14): a server whose users carry today_days but not monthly_days nor total_days. The
     * days migration adds each one that is missing, not all three or none (a check of the first column alone left the other two out, or
     * met 1060 when it added all three), and the columns that were there keep their type and what they hold.
     */
    public function test_agencies_install_on_a_server_whose_users_carry_some_of_the_columns_only(): void
    {
        $legacy = [
            'agency_id' => 'BIGINT NOT NULL DEFAULT 0',
            'today_days' => 'INT NOT NULL DEFAULT 0',
            'exchange_diamonds' => 'DOUBLE NOT NULL DEFAULT 0',
        ];
        $userId = 0;
        $this->installOnAnEmptyServer('AgencyApp', 'agencies', self::AGENCY_TABLES, self::AGENCY_OWN_BACKUPS, false, function ($c) use ($legacy, &$userId) {
            foreach ($legacy as $column => $type) {
                $c->statement("ALTER TABLE `users` ADD COLUMN `{$column}` {$type}");
            }
            $userId = (int) $c->table('users')->insertGetId(['name' => 'QA-PART', 'email' => 'qa-part-' . uniqid() . '@example.test', 'today_days' => 7, 'exchange_diamonds' => 55]);
        });

        $c = DB::connection('ci');
        foreach (['agency_id', 'today_days', 'monthly_days', 'total_days', 'join_agency_date', 'exchange_diamonds'] as $column) {
            $this->assertTrue($c->getSchemaBuilder()->hasColumn('users', $column), "{$column} is there after the install");
        }
        $this->assertStringStartsWith('int', strtolower((string) $c->selectOne("SHOW COLUMNS FROM `users` LIKE 'today_days'")->Type), 'the column that was there keeps its type');
        $this->assertStringStartsWith('smallint', strtolower((string) $c->selectOne("SHOW COLUMNS FROM `users` LIKE 'monthly_days'")->Type), 'a missing one is added as the migration adds it');
        $row = (array) $c->table('users')->where('id', $userId)->first();
        $this->assertSame(['7', '0', '0', '55'], array_map('strval', [$row['today_days'], $row['monthly_days'], $row['total_days'], $row['exchange_diamonds']]), 'what was there stays, what was added starts at 0');
    }

    /** payment_gateways first, agencies after: its add_coins_to_agencies found no agencies table and did nothing, so the table must get the column from agencies */
    public function test_agencies_installed_after_the_gateways_still_get_their_coins_column(): void
    {
        $this->installOnAnEmptyServer('AgencyApp', 'agencies', self::AGENCY_TABLES, self::AGENCY_OWN_BACKUPS, false, function ($c) {
            foreach (['2024_07_15_161227_add_coins_to_agencies', '2025_05_13_090728_change_coins_column_in_agencies_table'] as $n) {
                $this->assertFileExists(base_path('Modules/PaymentGateways/Database/Migrations/' . $n . '.php'));
                $c->table('migrations')->insert(['migration' => $n, 'batch' => 1]);
            }
        });

        $this->assertAgenciesHaveTheirCoins();
    }

    /**
     * `bd` needs `payment_gateways` first, and installing that on an empty server is judged by the installer on its own
     * migrations (not this feature's): this test reads only what the plan says about `agencies` and `bd`.
     */
    public function test_the_plan_of_bd_on_a_server_that_never_had_it_has_no_destructive_migration_of_bd_or_agencies(): void
    {
        $this->buildTheEmptyServer('Bd', 'bd', [], true);
        $names = $this->migrationNames('Bd');
        $this->assertSame(0, DB::connection('ci')->table('migrations')->whereIn('migration', $names)->count());

        [, $out] = $this->runArtisan(['feature:install', 'bd', '--no-interaction']);

        $this->assertMatchesRegularExpression('/install\s+bd\s.*will be created CLOSED, ' . count($names) . ' pending migration/', $out, 'the plan covers every migration of bd: ' . $out);
        $this->assertDoesNotMatchRegularExpression('/^(bd|agencies|admin_positions): /m', preg_replace('/\e\[[0-9;]*m/', '', $out), $out);
    }
}
