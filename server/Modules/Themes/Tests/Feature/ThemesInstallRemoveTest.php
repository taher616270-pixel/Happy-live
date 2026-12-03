<?php

declare(strict_types=1);

namespace Modules\Themes\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The themes feature, through the REAL commands (the pattern of LevelsChargeInstallRemoveTest).
 *
 * A scratch database is cloned from the test database (every table, but no switch row of themes and none of its migrations), the
 * real artisan commands run against it with the module switched off in a throw-away modules_statuses.json, and each promise is read
 * back from that database:
 *
 *   feature:install themes     the module on, a CLOSED switch row, the permission planted; again: nothing changes
 *   feature:remove themes      the module off, the switch closed, nothing dropped
 *   feature:install themes     again: no new row
 *
 * The three old look modules are gone (owner, 2026-11-19): a statuses file that still lists them as true (the demo and nuo servers had them) must not
 * make any command fail.
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class ThemesInstallRemoveTest extends TestCase
{
    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_th';
        $this->dir = sys_get_temp_dir() . '/themes-trial-' . bin2hex(random_bytes(4));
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

    private function buildTheServer(): void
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
        $mine = "('themes')";
        foreach ([
            'migrations' => "migration NOT LIKE '%open_the_themes_switch_row%' AND migration NOT LIKE '%drop_the_legacy_look_picker%'",
            'admin_roles' => '1=1',
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN {$mine}",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.th' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('th');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Wallet' => true, 'RoomData' => true, 'Profile' => true, 'VoiceRooms' => true, 'AdvancedLogin' => true, 'LoginPhone' => true, 'Themes' => false, 'Theme' . '1' => true, 'Theme' . '2' => true, 'Theme' . '3' => true]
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

    private function moduleOn(string $module): bool
    {
        return (bool) json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module];
    }

    private function row(string $slug): ?int
    {
        $v = DB::connection('th')->table('app_features')->where('slug', $slug)->value('status');

        return $v === null ? null : (int) $v;
    }

    private function footprint(): array
    {
        $c = DB::connection('th');

        return [
            'migrations' => $c->table('migrations')->count(),
            'switch_rows' => $c->table('app_features')->where('slug', 'themes')->count(),
            'settings' => $c->table('settings')->count(),
        ];
    }

    public function test_install_open_remove_and_install_again(): void
    {
        $this->buildTheServer();
        $c = DB::connection('th');
        $before = $this->footprint();
        $this->assertSame(0, $before['switch_rows']);
        $this->assertFalse($this->moduleOn('Themes'));

        [$code, $out] = $this->runArtisan(['feature:install', 'themes']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($before, $this->footprint(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', 'themes', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertTrue($this->moduleOn('Themes'));
        $this->assertSame(0, $this->row('themes'), 'installed CLOSED');
        $installed = $this->footprint();
        foreach (glob(base_path('Modules/Themes/Database/Migrations/*.php')) as $file) {
            $name = basename($file, '.php');
            $this->assertTrue($c->table('migrations')->where('migration', $name)->exists(), "the install ran {$name}");
        }
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, $c->table('app_features')->whereIn('slug', ['theme' . '_1', 'theme' . '_2', 'theme' . '_3'])->count(), 'the old add-ons leave no switch row');

        // the manifest itself: one name that is a translation key, no field per language (red on a feature.json that still carries name_ar)
        $declared = json_decode((string) file_get_contents(base_path('Modules/Themes/feature.json')), true)['slots']['panel_permissions'][0];
        $this->assertArrayNotHasKey('name_ar', $declared);
        $this->assertTrue(\App\Support\I18n\OneTranslatedName::isKey($declared['name']), 'the permission name is a translation key');

        $perm = $c->table('admin_permissions')->where('slug', 'themes.manage')->first();
        $this->assertNotNull($perm, 'the permission is planted');
        $this->assertSame('Manage the themes', $perm->name, 'the English name comes from the translation key, not the key itself');
        $this->assertSame('إدارة الثيمات', $perm->name_ar);

        [$code, $out] = $this->runArtisan(['feature:install', 'themes', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'installing again changes nothing');

        [$code, $out] = $this->runArtisan(['feature:open', 'themes']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $this->row('themes'));

        [$code, $out] = $this->runArtisan(['feature:remove', 'themes', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertFalse($this->moduleOn('Themes'));
        $this->assertSame(0, $this->row('themes'), 'the switch is closed');
        $this->assertSame($installed, $this->footprint(), 'no row, no migration and no setting was dropped');

        [$code, $out] = $this->runArtisan(['feature:install', 'themes', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertTrue($this->moduleOn('Themes'));
    }
}
