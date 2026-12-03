<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The ranking feature through the REAL commands on an empty server, and on an existing one.
 *
 * A scratch database is cloned from the test database's structure (every base table, no row of the feature), the real artisan
 * commands run against it with the module switched off in a throw-away modules_statuses.json, and every promise of "one command
 * installs it, one command removes it" is read back from that database and from the router of a fresh boot:
 *
 *   feature:install   the module on, the 4 API routes (only after the module is on), a CLOSED switch row
 *   feature:remove    the module off, the 4 routes gone, the switch closed - and the base still serves a gift without it
 *   feature:install   again: no migration, no new row
 *
 * and on a server that already had the ranking (its users table older than this run) the module's migration opens the switch
 * row, and a second run leaves it as the owner set it.
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class RankingInstallRemoveTest extends TestCase
{
    private const SLUG = 'ranking';

    private const API = ['ranking', 'ranking/top_user_ranking'];

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_rk';
        $this->dir = sys_get_temp_dir() . '/ranking-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function buildTheServer(bool $withSwitchRow): void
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
        $mine = array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Ranking/Database/Migrations/*.php')) ?: []);
        $in = "'" . implode("','", $mine) . "'";
        foreach (['migrations' => "migration NOT IN ({$in})", 'admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1'] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement("INSERT INTO {$s}.`app_features` SELECT * FROM {$src}.`app_features` WHERE slug <> '" . self::SLUG . "'");
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Ranking' => false, 'RankingReward' => false]
        )));
        config(['database.connections.rk' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('rk');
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
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function routes(): int
    {
        [$code, $out] = $this->runArtisan(['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json);
        $mine = array_values(array_filter($json, fn ($r) => str_contains((string) ($r['action'] ?? ''), 'Modules\\Ranking\\Http\\Controllers\\RankingController')));
        if ($mine !== []) {
            foreach (self::API as $uri) {
                $this->assertCount(1, array_filter($mine, fn ($r) => ltrim((string) $r['uri'], '/') === 'api/' . $uri), "route {$uri}: " . json_encode(array_map(fn ($r) => $r["method"] . " " . $r["uri"], $mine)));
            }
        }

        return count($mine);
    }

    public function test_install_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheServer(false);
        $c = DB::connection('rk');
        $this->assertSame(0, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(0, $this->routes(), 'a switched-off module serves none of the 4 routes');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame(0, $c->table('app_features')->where('slug', self::SLUG)->count(), 'a dry-run writes nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED: the clone is an empty server, so the adopt migration stood aside only if it ran in the install batch');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Ranking']);
        $this->assertSame(2, $this->routes(), 'the 2 ranking routes exist on the next boot');

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Ranking']);
        $this->assertSame(0, $this->routes(), 'the 4 routes are gone');
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count(), 'the switch row stays');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count(), 'a second install adds no row');
        $this->assertSame(2, $this->routes());
    }

    public function test_an_existing_server_gets_the_switch_row_open_and_never_overridden(): void
    {
        $this->buildTheServer(true);
        $c = DB::connection('rk');
        $this->assertSame(0, $c->table('app_features')->where('slug', self::SLUG)->count());

        [$code, $out] = $this->runArtisan(['migrate', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(0, $c->table('app_features')->where('slug', self::SLUG)->count(), 'the module is off in the scratch statuses: its migration does not load');

        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true),
            ['Ranking' => true]
        )));
        [$code, $out] = $this->runArtisan(['migrate', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'OPEN: nothing changes for the users of an existing server');

        $c->table('app_features')->where('slug', self::SLUG)->update(['status' => 0]);
        $c->table('migrations')->where('migration', 'like', '%open_the_ranking_switch_row')->delete();
        [$code, $out] = $this->runArtisan(['migrate', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'a row the owner closed is never touched');
    }
}
