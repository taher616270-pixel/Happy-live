<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Levels as a feature, through the REAL commands on an empty server (the pattern of InvitationInstallRemoveTest).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the four level tables, no
 * migration row of the module), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json, and each promise is read back from that database:
 *
 *   feature:install   the 4 tables (the ladder under its final name level_tiers), the module's migrations as Ran, a CLOSED switch
 *   feature:remove    the module off, the switch closed - every table and every row still there
 *   feature:install   again: no migration, no new row, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class LevelsInstallRemoveTest extends TestCase
{
    private const SLUG = 'levels';

    private const TABLES = ['level_tiers', 'change_level_histories', 'level_intervals', 'reward_level_intervals', 'winner_level_intervals'];

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_lv';
        $this->dir = sys_get_temp_dir() . '/levels-trial-' . bin2hex(random_bytes(4));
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

    /** @return list<string> the module's migration names */
    private function mine(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Levels/Database/Migrations/*.php')) ?: []);
    }

    private function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, self::TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->mine()) . "'";
        foreach (['migrations' => "migration NOT IN ({$in})", 'admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . self::SLUG . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.lv' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('lv');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Levels' => false, 'LevelsCharge' => false]
        )));
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** @return array<string,bool> */
    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('lv')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function footprint(): array
    {
        $c = DB::connection('lv');

        return [
            'ran' => $c->table('migrations')->whereIn('migration', $this->mine())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('lv');
        $none = array_fill_keys(self::TABLES, false);
        $all = array_fill_keys(self::TABLES, true);

        $this->assertSame($none, $this->tables());
        $this->assertSame(['ran' => 0, 'switch_rows' => 0], $this->footprint());

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($none, $this->tables(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the four tables exist, the ladder under its final name');
        $this->assertFalse($c->getSchemaBuilder()->hasTable('vips'), 'the first name of the ladder table is gone: the module renames it in the same run');
        $installed = $this->footprint();
        $this->assertSame(count($this->mine()), $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Levels']);
        $this->assertSame(0, $c->table('level_tiers')->count(), 'the install makes no level: the levels come in empty and the admin adds them');
        $this->assertSame(1, $c->table('configs')->whereIn('name', ['exp_charge_percentage'])->count(), 'the exp settings still come with it');

        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $c->table('level_tiers')->insert(['type' => 2, 'level' => 1000, 'exp' => 10, 'img' => 'x', 'name' => 'b']);
        $rows = $c->table('level_tiers')->count();

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the tables survive');
        $this->assertSame($rows, $c->table('level_tiers')->count(), 'and so does every row');
        $this->assertSame($installed, $this->footprint());
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Levels']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, $c->table('level_tiers')->count(), 'and drops nothing');
        [, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }
}
