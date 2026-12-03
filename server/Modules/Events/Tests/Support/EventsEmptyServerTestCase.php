<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Support;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Shared by the two install/remove trials (EventsInstallTest, EventsRemoveTest): the events feature and its add-ons (weekly_star, pk_event, charge_king) through the REAL commands on a
 * server that never had any of them.
 *
 * A scratch database is cloned from the test database's structure (every base table; none of the events tables, panel rows or switch rows),
 * the real artisan commands run against it with the modules switched off in a throw-away modules_statuses.json, and each promise of
 * "one command installs it, one command removes it" is read back from that database and from the router of a fresh boot:
 *
 *   feature:install charge_king   plans and installs events + charge_king (an add-on brings what it sits on), every
 *                                 switch CLOSED, the tables, the panel rows, the routes of exactly those
 *   feature:install weekly_star   adds one more add-on: its API, its admin screens and its public page
 *   feature:remove events         refused while an add-on is on
 *   feature:remove <each>         the module off, its routes gone, the switch closed; every table, row and permission still there
 *   feature:install again         no migration, no new row anywhere, nothing dropped
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
abstract class EventsEmptyServerTestCase extends TestCase
{
    /** those of this trial, and the weekly CP add-on (its own trial: tests/Feature/EventWeeklyCp) held off so the events can be installed alone */
    protected const MODULES = ['Events', 'EventWeeklyStar', 'EventPk', 'EventChargeKing', 'EventWeeklyCp'];

    protected const SLUG_MODULE = [
        'events' => 'Events', 'weekly_star' => 'EventWeeklyStar',
        'pk_event' => 'EventPk', 'charge_king' => 'EventChargeKing',
    ];

    protected const TABLES = [
        'events' => ['weekly_stars', 'weekly_star_gifts', 'rewards', 'winners', 'winner_rewards', 'general_roles'],
        'pk_event' => ['pk_events', 'pk_rewards', 'pk_winners', 'reward_winner_pks'],
        'charge_king' => ['charge_king_winners', 'charge_events', 'reward_charges', 'user_charge_events'],
    ];

    /** permission slugs each feature plants (the five methods of every key, or the listed ones) */
    protected const PERMISSIONS = [
        'events' => ['browse-general-roles', 'create-general-roles', 'edit-general-roles', 'delete-general-roles', 'show-general-roles', 'browse-event_report', 'return-switch-event_report'],
        'weekly_star' => ['browse-weekly-star', 'create-weekly-star', 'edit-weekly-star', 'delete-weekly-star', 'show-weekly-star', 'browse-weekly_star_rewards', 'create-weekly_star_rewards', 'edit-weekly_star_rewards', 'delete-weekly_star_rewards', 'show-weekly_star_rewards'],
        'pk_event' => ['browse-pk-event', 'create-pk-event', 'edit-pk-event', 'delete-pk-event', 'show-pk-event', 'browse-pk-event-rewards', 'create-pk-event-rewards', 'edit-pk-event-rewards', 'delete-pk-event-rewards', 'show-pk-event-rewards'],
        'charge_king' => ['browse-charge-king', 'create-charge-king', 'edit-charge-king', 'delete-charge-king', 'show-charge-king', 'browse-target-event', 'create-target-event', 'edit-target-event', 'delete-target-event', 'show-target-event', 'browse-gift-target-event', 'create-gift-target-event', 'edit-gift-target-event', 'delete-gift-target-event', 'show-gift-target-event'],
    ];

    protected const LEAVES = [
        'events' => ['event-reports', 'general-rols'],
        'weekly_star' => ['weekly-events-new'],
        'pk_event' => ['pk-events'],
        'charge_king' => ['target-events'],
    ];

    /** a controller of each feature: the identity of its routes (the uri alone could be anybody's) */
    protected const MARK = [
        'events' => 'Modules\\Events\\Http\\Controllers\\web\\EventReportController',
        'weekly_star' => 'Modules\\EventWeeklyStar\\Http\\Controllers\\',
        'pk_event' => 'Modules\\EventPk\\Http\\Controllers\\',
        'charge_king' => 'Modules\\EventChargeKing\\Http\\Controllers\\',
    ];

    protected string $scratch;

    protected string $dir;

    protected string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_ev';
        $this->dir = sys_get_temp_dir() . '/events-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->rm($this->dir);
        parent::tearDown();
    }

    protected function rm(string $p): void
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

    protected function allTables(): array
    {
        return array_merge(...array_values(self::TABLES));
    }

    protected function allPermissions(): array
    {
        return array_merge(...array_values(self::PERMISSIONS));
    }

    protected function migrationNames(): array
    {
        $names = [];
        foreach (self::MODULES as $m) {
            foreach (glob(base_path("Modules/{$m}/Database/Migrations/*.php")) ?: [] as $f) {
                $names[] = basename($f, '.php');
            }
        }

        return $names;
    }

    /** the base as a server that never had the events: structure of everything, rows of the few tables the commands read */
    protected function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, $this->allTables(), true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->migrationNames()) . "'";
        $perm = "'" . implode("','", $this->allPermissions()) . "'";
        $leaves = "'" . implode("','", array_merge(...array_values(self::LEAVES))) . "'";
        $slugs = "'" . implode("','", array_keys(self::SLUG_MODULE)) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "uri NOT IN ({$leaves}) AND NOT (title = 'Events' AND parent_id = 0) AND uri <> 'event-period'",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ({$slugs})",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        // gift_logs.pk is the base's (the gift sender writes it): its migration is a base migration and stays Ran in the clone

        config(['database.connections.ev' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('ev');
        $status = json_decode((string) file_get_contents(base_path('modules_statuses.json')), true);
        foreach (self::MODULES as $m) {
            $status[$m] = false;
        }
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($status));
    }

    /** @return array{0:int,1:string} */
    protected function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 600);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    protected function moduleOn(string $module): bool
    {
        return (bool) json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[$module];
    }

    /**
     * Every route of a fresh boot of the scratch server, read from the router. (route:list builds each controller to read its middleware,
     * and a controller of another feature gates on a switch in its constructor: with the charge tiers' switch closed it aborts the listing.)
     *
     * @return list<array{uri:string,action:string}>
     */
    protected function routeTable(): array
    {
        $script = $this->dir . '/routes.php';
        file_put_contents($script, '<?php
$base = ' . var_export(base_path(), true) . ';
require $base . "/vendor/autoload.php";
$app = require $base . "/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows = [];
foreach ($app["router"]->getRoutes()->getRoutes() as $r) { $rows[] = ["uri" => $r->uri(), "action" => $r->getActionName()]; }
echo "<<<ROUTES" . json_encode($rows) . "ROUTES>>>";
');
        $p = new Process([PHP_BINARY, $script], base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 600);
        $p->run();
        $out = $p->getOutput();
        $this->assertSame(0, $p->getExitCode(), $out . $p->getErrorOutput());
        $this->assertMatchesRegularExpression('/<<<ROUTES(.*)ROUTES>>>/s', $out, 'the boot did not answer: ' . substr($out . $p->getErrorOutput(), 0, 400));
        preg_match('/<<<ROUTES(.*)ROUTES>>>/s', $out, $m);

        return json_decode($m[1], true);
    }

    /** @return array<string,int> slug => how many routes of that feature this boot has (matched by its controller namespace) */
    protected function routes(): array
    {
        $count = array_fill_keys(array_keys(self::MARK), 0);
        $this->lastRouteTable = $this->routeTable();
        foreach ($this->lastRouteTable as $r) {
            $action = ltrim($r['action'], '\\');
            foreach (self::MARK as $slug => $mark) {
                if (str_starts_with($action, $mark)) {
                    $count[$slug]++;
                }
            }
        }

        return $count;
    }

    /** @var list<array{uri:string,action:string}>|null the table the last routes() call read: a uri is asked of the boot just counted, not of a new one (each boot is ~8 s) */
    private ?array $lastRouteTable = null;

    /** one uri of a feature must be there, whichever of its routes it is (asked right after routes(), of the same boot) */
    protected function hasUri(string $needle): bool
    {
        return count(array_filter($this->lastRouteTable ?? $this->routeTable(), fn ($r) => ltrim($r['uri'], '/') === $needle)) > 0;
    }

    protected function tables(array $of): array
    {
        $out = [];
        foreach ($of as $t) {
            $out[$t] = DB::connection('ev')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    /** the numbers that must not move when a feature is installed a second time */
    protected function footprint(): array
    {
        $c = DB::connection('ev');
        $slugs = array_keys(self::SLUG_MODULE);

        return [
            'permissions' => $c->table('admin_permissions')->whereIn('slug', $this->allPermissions())->count(),
            'menu' => $c->table('admin_menu')->whereIn('uri', array_merge(...array_values(self::LEAVES)))->count() + $c->table('admin_menu')->where('title', 'Events')->count(),
            'records' => $c->table('feature_panel_rows')->whereIn('feature_slug', $slugs)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(),
            'switch_rows' => $c->table('app_features')->whereIn('slug', $slugs)->count(),
        ];
    }

    protected function switchOf(string $slug): int
    {
        return (int) DB::connection('ev')->table('app_features')->where('slug', $slug)->value('status');
    }
}
