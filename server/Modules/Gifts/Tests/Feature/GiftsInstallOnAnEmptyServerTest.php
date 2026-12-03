<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A buyer installs the gifts, then the lucky gifts, on a server that has the base and the features they require (wallet,
 * animated media) and nothing else: no rooms, no room target, no live, no moments.
 *
 * A scratch database is cloned from the test database's structure minus the tables and the migration rows of every other
 * feature; the REAL `feature:install ... --apply` runs against it with every other module switched off in a throw-away
 * modules_statuses.json. What the buyer is promised is read back: exit code 0, the tables, every migration marked Ran, CLOSED.
 *
 * The first test needs no database: no migration or replay of the two features may load a file from another feature (a replay
 * of a base migration that only exists in a feature the buyer may not have fataled the install: a `require` of a missing file).
 * The installer trusts the modules' old migrations only for their signed build: sign again before reading a red here as a fault.
 */
final class GiftsInstallOnAnEmptyServerTest extends TestCase
{
    private const KEEP = ['Wallet', 'AnimatedMedia'];

    private string $scratch = '';

    private string $source = '';

    private string $dir = '';

    protected function tearDown(): void
    {
        if ($this->scratch !== '') {
            DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
            $this->rm($this->dir);
        }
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

    /** @return list<string> */
    private static function migrationNames(string $module): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: []);
    }

    /** @return array<string,mixed> */
    private static function manifest(string $module): array
    {
        return json_decode((string) file_get_contents(base_path("Modules/{$module}/feature.json")), true);
    }

    public function test_no_migration_or_replay_of_the_gifts_loads_a_file_from_another_feature(): void
    {
        foreach (['Gifts', 'LuckyGifts'] as $module) {
            foreach (glob(base_path("Modules/{$module}/Database/Migrations/*.php")) ?: [] as $file) {
                $src = (string) file_get_contents($file);
                if (! preg_match("/BaseMigrationReplay::replay\('([^']+)'/", $src, $m)) {
                    continue;
                }
                $own = is_file(base_path("Modules/{$module}/Database/Replays/{$m[1]}.php"));
                $base = is_file(base_path("database/migrations/{$m[1]}.php"));
                $this->assertTrue($own || $base, basename($file) . " replays {$m[1]}, which is neither in the base nor in Modules/{$module}/Database/Replays: the install would require a file the buyer may not have");
            }
        }
    }

    /** the base plus the features the gifts require, as a server that never had any other feature */
    private function buildTheEmptyServer(): void
    {
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_gi';
        $this->dir = sys_get_temp_dir() . '/gifts-install-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        $others = [];
        $otherMigrations = [];
        $perms = [];
        $leaves = [];
        $statuses = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach (array_keys($statuses) as $module) {
            $statuses[$module] = in_array($module, self::KEEP, true);
            if (in_array($module, self::KEEP, true) || ! is_file(base_path("Modules/{$module}/feature.json"))) {
                continue;
            }
            $manifest = self::manifest($module);
            $others = array_merge($others, $manifest['slots']['data']['tables'] ?? []);
            $otherMigrations = array_merge($otherMigrations, self::migrationNames($module));
            if (in_array($module, ['Gifts', 'LuckyGifts'], true)) {
                $perms = array_merge($perms, array_column($manifest['slots']['panel_permissions'] ?? [], 'key'));
                foreach ($manifest['slots']['panel_menu'] ?? [] as $section) {
                    foreach ($section['children'] ?? [] as $child) {
                        $leaves[] = (string) $child['uri'];
                    }
                }
            }
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));

        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $skip = array_map('strtolower', $others);
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array(strtolower($table), $skip, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $migs = $this->quoted($otherMigrations ?: ['-']);
        $perm = $this->quoted($perms ?: ['-']);
        $leaf = $this->quoted($leaves ?: ['-']);
        foreach ([
            'migrations' => "migration NOT IN ({$migs})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "uri IS NULL OR uri NOT IN ({$leaf})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ('gifts','lucky')",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        // the test database already ran the gifts: the columns they add to base tables are not there on a server that never had them
        foreach (['users' => 'users-columns.json', 'user_settings' => 'user-settings-columns.json'] as $table => $file) {
            $owned = array_keys(json_decode((string) file_get_contents(base_path('Modules/Gifts/Database/' . $file)), true)['columns']);
            foreach ($owned as $column) {
                if (DB::getSchemaBuilder()->hasColumn($table, $column) && DB::connection()->selectOne('SELECT COUNT(*) AS n FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ?', [$this->scratch, $table, $column])->n > 0) {
                    DB::statement("ALTER TABLE {$s}.`{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return array{0:int,1:string} */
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

    public function test_the_gifts_then_the_lucky_gifts_install_on_a_server_without_the_rooms(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection();
        $scratchHas = fn (string $t): bool => (int) $c->selectOne('SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = ? AND table_name = ?', [$this->scratch, $t])->n === 1;

        $this->assertFalse($scratchHas('rooms'), 'the server really has no rooms');
        $this->assertFalse($scratchHas('room_targets'), 'the server really has no room target');
        $this->assertFalse($scratchHas('gift_logs'));

        foreach ([['gifts', 'Gifts', ['gifts', 'gift_categories', 'gift_logs', 'user_gifts']], ['lucky', 'LuckyGifts', ['f_lucky__rounds', 'f_lucky__pools', 'f_lucky__settings']]] as [$slug, $module, $tables]) {
            [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force', '--no-interaction']);
            $this->assertSame(0, $code, $out);
            $this->assertMatchesRegularExpression('/installed: [a-z_, ]*\b' . $slug . '\b/', $out);
            foreach ($tables as $t) {
                $this->assertTrue($scratchHas($t), "the install of {$slug} created {$t}");
            }
            $names = self::migrationNames($module);
            $ran = (int) $c->selectOne('SELECT COUNT(*) AS n FROM `' . $this->scratch . '`.migrations WHERE migration IN (' . $this->quoted($names) . ')')->n;
            $this->assertSame(count($names), $ran, "every migration of {$slug} is marked Ran");
            $this->assertSame(0, (int) $c->selectOne('SELECT status FROM `' . $this->scratch . '`.app_features WHERE slug = ?', [$slug])->status, "{$slug} installed CLOSED");
            $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
            $this->assertTrue($statuses[$module], 'the installer switched the module on');
        }
    }
}
