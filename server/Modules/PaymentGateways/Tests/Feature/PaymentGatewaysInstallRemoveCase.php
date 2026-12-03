<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Each of the six gateway add-ons (PayPal, Stripe, Codapay, OPay, CashFree, NowPayments), one by one, through the REAL commands on a server that already has the payment gateways (the pattern of
 * LevelsChargeInstallRemoveTest).
 *
 * A scratch database is cloned from the test database, the real artisan commands run against it with the add-on switched off in a
 * throw-away modules_statuses.json, and each promise is read back from that database:
 *
 *   feature:install payment_stripe   a CLOSED switch row, the module on; no table, no migration
 *   feature:remove payment_gateways  refused while an add-on is on (it cannot work without its parent)
 *   feature:remove payment_stripe    the module off, the switch closed; the coin packages and the orders of the gateway still there
 *   feature:install payment_stripe   again: no new row, nothing dropped
 *
 * One install/remove round takes about 40 seconds, so the six gateways are split over three classes of two (PayPal+Stripe, Codapay+OPay,
 * CashFree+NowPayments), each under the three minutes a run may take; the round itself is this class.
 * The shared test database is only read. The scratch database is dropped at the end.
 */
abstract class PaymentGatewaysInstallRemoveCase extends TestCase
{
    private string $slug = '';

    private string $module = '';

    private string $type = '';

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_pg';
        $this->dir = sys_get_temp_dir() . '/payment-gateways-trial-' . bin2hex(random_bytes(4));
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

    private function buildTheServerWithGateways(): void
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
        foreach (['migrations' => '1=1', 'admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . $this->slug . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.pg' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('pg');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            [$this->module => false]
        )));
    }

    /**
     * The add-on is installed on a server that has what it requires, as a real install does: a feature it requires that is off here
     * (codapay requires profile) is installed first, so the test does not depend on which features the environment's statuses file has on.
     */
    private function installTheFeaturesTheAddOnRequires(): void
    {
        $requires = json_decode((string) file_get_contents(base_path('Modules/' . $this->module . '/feature.json')), true)['requires'] ?? [];
        foreach ($requires as $requirement) {
            $slug = explode('@', $requirement)[0];
            if (str_starts_with($slug, 'base:') || $slug === 'payment_gateways') {
                continue;
            }
            foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $feature) {
                if ((json_decode((string) file_get_contents($feature), true)['slug'] ?? '') !== $slug) {
                    continue;
                }
                $module = basename(dirname($feature));
                $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
                if (empty($statuses[$module])) {
                    [$code, $out] = $this->runArtisan(['feature:install', $slug, '--apply', '--force']);
                    $this->assertSame(0, $code, "the required feature {$slug} installs first: {$out}");
                    $this->assertTrue($this->moduleOn($module), "{$slug} is on after its install");
                }
            }
        }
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

    private function footprint(): array
    {
        $c = DB::connection('pg');

        return [
            'migrations' => $c->table('migrations')->count(),
            'switch_rows' => $c->table('app_features')->where('slug', $this->slug)->count(),
            'payment_coins' => $c->table('payment_coins')->count(),
            'coin_logs' => $c->table('coin_logs')->count(),
        ];
    }

    /**
     * The migrations the add-on carries (Database/Migrations) and which of them this server has not run yet. An add-on that carries
     * migrations must declare them in its feature.json (tables, alters or legacy_migrations); a gateway that declares nothing owns none.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function ownMigrations(\Illuminate\Database\Connection $c): array
    {
        $files = array_map(fn (string $p): string => basename($p, '.php'), glob(base_path('Modules/' . $this->module . '/Database/Migrations/*.php')) ?: []);
        if ($files !== []) {
            $data = json_decode((string) file_get_contents(base_path('Modules/' . $this->module . '/feature.json')), true)['slots']['data'] ?? [];
            $this->assertNotSame([], array_filter([$data['tables'] ?? [], $data['alters'] ?? [], $data['legacy_migrations'] ?? []]), 'an add-on with migrations declares them in feature.json');
        }
        $done = $c->table('migrations')->whereIn('migration', $files)->pluck('migration')->all();

        return [$files, array_values(array_diff($files, $done))];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the gateways this class installs and removes */
    abstract public static function gateways(): array;

    /** @dataProvider gateways */
    public function test_install_open_remove_and_install_again_on_a_server_with_the_gateways(string $slug, string $module, string $type): void
    {
        [$this->slug, $this->module, $this->type] = [$slug, $module, $type];
        $this->buildTheServerWithGateways();
        $c = DB::connection('pg');
        $this->installTheFeaturesTheAddOnRequires();
        $before = $this->footprint();
        [$ownFiles, $ownPending] = $this->ownMigrations($c);
        $this->assertSame(0, $before['switch_rows']);
        $this->assertFalse($this->moduleOn($this->module));

        [$code, $out] = $this->runArtisan(['feature:install', $this->slug]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($before, $this->footprint(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', $this->slug, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $installed = $this->footprint();
        $this->assertSame($before['migrations'] + count($ownPending), $installed['migrations'], 'install records the migrations the add-on carries that this server has not run yet, and no other');
        $this->assertSame(count($ownFiles), $c->table('migrations')->whereIn('migration', $ownFiles)->count(), 'every migration the add-on carries is recorded after install');
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', $this->slug)->value('status'), 'installed CLOSED');
        $this->assertTrue($this->moduleOn($this->module));

        [$code, $out] = $this->runArtisan(['feature:open', $this->slug]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', $this->slug)->value('status'));

        [$code, $out] = $this->runArtisan(['feature:remove', 'payment_gateways', '--apply', '--force']);
        $this->assertNotSame(0, $code, 'the parent cannot go while the add-on is on');
        $this->assertTrue(
            preg_match('/: (.+) cannot work without it/', $out, $m) === 1 && in_array($this->slug, array_map('trim', explode(',', $m[1])), true),
            "{$this->slug} must be in the list of the children that block the parent: {$out}"
        );

        $package = $c->table('payment_coins')->where('type', $this->type)->where('package_type', 'user')->value('id')
            ?? $c->table('payment_coins')->insertGetId(['title' => 'gateway-trial', 'type' => $this->type, 'status' => 1, 'package_type' => 'user', 'photo' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $installed = $this->footprint();

        [$code, $out] = $this->runArtisan(['feature:remove', $this->slug, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'the packages, the orders and the switch row stay');
        $this->assertSame(1, (int) $c->table('payment_coins')->where('id', $package)->count(), 'removing the gateway deletes no package');
        $this->assertFalse($this->moduleOn($this->module));
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', $this->slug)->value('status'), 'the switch is closed');

        [$code, $out] = $this->runArtisan(['feature:install', $this->slug, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertTrue($this->moduleOn($this->module));
    }
}
