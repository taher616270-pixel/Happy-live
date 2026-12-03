<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The advanced-login feature (advanced_login) through the REAL commands on an empty server: a scratch database cloned from the
 * test database's structure (no sign-ups, no switch row, none of the feature's migrations), then
 *   feature:install   a CLOSED switch row (the adopt migration leaves a server without phone / social users alone), the module on,
 *                     its migration as Ran, no table and no route of its own
 *   feature:open / feature:remove   the switch closes, nothing is deleted
 *   feature:install again           nothing pending, no new row
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class AdvancedLoginInstallRemoveTest extends TestCase
{
    private const SLUG = 'advanced_login';

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_al';
        $this->dir = sys_get_temp_dir() . '/advanced-login-trial-' . bin2hex(random_bytes(4));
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

    private function migrationNames(): array
    {
        $names = [];
        foreach (['AdvancedLogin'] as $m) {
            foreach (glob(base_path("Modules/{$m}/Database/Migrations/*.php")) ?: [] as $f) {
                $names[] = basename($f, '.php');
            }
        }

        return $names;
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
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->migrationNames()) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => '1=1',
            'admin_menu' => '1=1',
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.dp' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('dp');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['AdvancedLogin' => false]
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
        ], null, 300);
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function on(): bool
    {
        return (bool) (json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['AdvancedLogin'] ?? false);
    }

    private function row(): ?object
    {
        return DB::connection('dp')->table('app_features')->where('slug', self::SLUG)->first();
    }

    private function ran(): int
    {
        return DB::connection('dp')->table('migrations')->whereIn('migration', $this->migrationNames())->count();
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('dp');
        $tablesBefore = count($c->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));

        $this->assertNull($this->row(), 'the server has no switch row');
        $this->assertSame(0, $this->ran());
        $this->assertFalse($this->on());

        // a plan writes nothing
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertNull($this->row());
        $this->assertSame(0, $this->ran());

        // install: a closed row, the migration Ran, no table of its own
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(0, (int) $this->row()->status, 'installed CLOSED: a server without phone or social sign-ups is not adopted open');
        $this->assertSame(count($this->migrationNames()), $this->ran());
        $this->assertTrue($this->on());
        $this->assertSame($tablesBefore, count($c->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")), 'the host creates no table');

        // open, then remove: the switch closes, the row stays
        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $this->row()->status);
        $file = $this->dir . '/modules_statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($file), true), ['LoginPhone' => true])));
        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertNotSame(0, $code, 'login_phone cannot work without the host: removing the host alone is refused');
        $this->assertTrue($this->on(), 'the refused removal changed nothing');
        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force', '--cascade']);
        $this->assertSame(0, $code, $out);
        $this->assertFalse($this->on());
        $this->assertSame(0, (int) $this->row()->status, 'the switch is closed');
        $this->assertSame(count($this->migrationNames()), $this->ran(), 'removing deletes no migration row');

        // install again: nothing pending, no second row
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(count($this->migrationNames()), $this->ran());
        [$code, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }
}
