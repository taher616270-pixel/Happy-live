<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A buyer installs the VIP for the first time: the REAL `feature:install vip --apply --force --no-interaction` runs on a server that never
 * had it. The installer's destructive-migration check must let the module's own old migrations through (slots.data.legacy_migrations, trusted only
 * for the signed build) and still refuse nothing else, so the command ends 0 and what the buyer is promised is read back from the database:
 * the tables, every migration marked Ran, a CLOSED switch.
 *
 * VipInstallRemoveTest also removes and installs again; this one is the plain first install (--force only skips the yes/no question, it does not skip the destructive-migration check).
 * The test also fails when the VIP was changed and not signed again: sign it (feature:catalogue vip --sign) before reading a red here as a fault.
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class VipInstallOnAnEmptyServerTest extends TestCase
{
    private const SLUG = 'vip';

    private const MODULE = 'Vip';

    private const TABLES = ['o_vips', 'users_vips', 'vip_privileges', 'vip_prev', 'user_privilege_switches'];

    /** the migrations that came with the base: the cloned base has them Ran already, as on a server that had the VIP before it moved */
    private const FROM_THE_BASE = [
        '2023_02_11_140722_add_vip_to_users_expire_to_ovip', '2024_03_27_123147_add_exp_to_o_vips',
        '2025_08_31_122929_add_receive_type_to_packs_and_users_vips_tables', '2026_05_04_075938_add_performance_indexes_to_tables', '2026_05_10_130200_add_missing_indexes',
    ];

    private string $scratch;

    private string $source;

    private string $dir;

    /** @var list<string> */
    private array $permissions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_vi';
        $this->dir = sys_get_temp_dir() . '/vip-install-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Vip/feature.json')), true);
        $this->permissions = array_column($manifest['slots']['panel_permissions'], 'key');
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

    /** @return list<string> */
    private function migrationNames(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Vip/Database/Migrations/*.php')) ?: []);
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
        $in = "'" . implode("','", array_diff($this->migrationNames(), self::FROM_THE_BASE)) . "'";
        $perm = "'" . implode("','", $this->permissions) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'VIP' AND uri NOT IN ('vip_privilege','vips_dedicate','ovip','wares-vips','ovip-settings')",
            'settings' => '1=1',
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.vi' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('vi');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            [self::MODULE => false]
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
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 600);
        $p->setInput('');
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function hasTable(string $table): bool
    {
        return DB::connection('vi')->getSchemaBuilder()->hasTable($table);
    }

    public function test_the_first_install_on_an_empty_server_passes_without_force_and_leaves_the_module_closed(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('vi');
        $pending = array_diff($this->migrationNames(), self::FROM_THE_BASE);

        foreach (self::TABLES as $t) {
            $this->assertFalse($this->hasTable($t), "the server really is empty of {$t}");
        }

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(count($pending), substr_count($out, 'migrate '), 'every migration of the module that is not already in the base is listed: ' . $out);
        $this->assertFalse($this->hasTable('users_vips'), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force', '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('destructive migration', $out);
        $this->assertMatchesRegularExpression('/installed: [^\r\n]*\bvip\b/', $out);

        foreach (self::TABLES as $t) {
            $this->assertTrue($this->hasTable($t), "the install created {$t}");
        }
        $this->assertSame(count($this->migrationNames()), $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(), 'every migration is marked Ran');
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
    }
}
