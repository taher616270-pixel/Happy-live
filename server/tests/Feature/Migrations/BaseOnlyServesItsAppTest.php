<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The base installed ALONE has to work for the person using it, not only to migrate (BaseMigratesAloneTest).
 *
 * Found on the first base-only test run: the profile tab said "something went wrong" because my-data asked for
 * the relations and tables of features that were not installed; user-app-setting for a payout relation;
 * my-store for a feature's balance; the panel dashboard failed on a feature's log and column; the sidebar carried 190 rows of
 * features nobody installed; and 17 app_features rows switched on features that were not there.
 *
 * A scratch database is migrated and seeded with every module off except the base's own (BASE_MODULES), then in a child process: a
 * person signs up and signs in, the endpoints of the profile and sign-in are called, every parameterless GET api/ route is called,
 * and every part of the owner dashboard is built. Nothing may answer 5xx, the profile endpoints must answer 200, no dashboard part
 * may fail, the sidebar is the base's rows and nothing else, and no app_features row exists.
 *
 * Slow on purpose (a full migrate and seed).
 */
final class BaseOnlyServesItsAppTest extends TestCase
{
    /** modules on in a base install: none */
    private const BASE_MODULES = [];

    /** the base's menu: section titles and leaf uris (a feature adds its own rows when installed) */
    private const BASE_SECTIONS = ['Dashboard', 'Users', 'Notifications', 'Users & Permissions', 'Settings', 'For Developers'];

    private const BASE_LEAVES = [
        'users', 'user-statistics', 'trashed-users',
        'bans', 'kit-library', 'notification-templates', 'auth/users', 'auth/roles',
        'account-settings', 'auth/logs', 'settings', 'third-party-settings', 'pages', 'languages', 'app-features',
        'default-app-screen-settings', 'auth/menu', '/queue-monitor', 'app-kit-library',
    ];

    /** answer 5xx on purpose or only in a local environment: a cancelled-payment page (StripeController::cancel) and a dev-only route */
    private const FIVE_HUNDRED_ALLOWED = ['api/payment/cancel'];

    private string $database = '';

    private string $statuses = '';

    protected function tearDown(): void
    {
        if ($this->database !== '') {
            DB::statement('DROP DATABASE IF EXISTS `' . $this->database . '`');
        }
        if ($this->statuses !== '' && is_file($this->statuses)) {
            @unlink($this->statuses);
        }
        parent::tearDown();
    }

    /** @return array{0:int,1:string} */
    private function childArtisan(array $args): array
    {
        $env = array_merge(getenv(), [
            'DB_DATABASE' => $this->database,
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->statuses,
            'APP_ENV' => 'testing',
            'ADMIN_EMAIL' => 'base-alone@example.test',
            'CACHE_DRIVER' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'ADMIN_EMAIL' => 'base-only@example.test',
        ]);
        $p = proc_open([PHP_BINARY, '-d', 'memory_limit=2G', 'artisan', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $this->assertIsResource($p);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($p), (string) preg_replace('/\e\[[0-9;]*m/', '', $out)];
    }

    public function test_a_base_alone_serves_the_profile_the_api_the_dashboard_and_shows_only_its_own_menu(): void
    {
        $this->database = 'appgo_baseonly_scratch_' . bin2hex(random_bytes(4));
        DB::statement('CREATE DATABASE `' . $this->database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $real = \App\Features\ModuleStatuses::allOff(base_path('Modules'));
        $this->statuses = sys_get_temp_dir() . '/baseonly-statuses-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($this->statuses, json_encode((object) array_map(static fn ($k) => in_array($k, self::BASE_MODULES, true), array_combine(array_keys($real), array_keys($real)))));

        [$code, $out] = $this->childArtisan(['migrate', '--force']);
        $this->assertSame(0, $code, 'migrate; last output: ' . substr($out, -800));
        [$seedCode, $seedOut] = $this->childArtisan(['db:seed', '--force']);
        $this->assertSame(0, $seedCode, 'db:seed; last output: ' . substr($seedOut, -800));

        // a base creates no view over a feature's table: every view it has is readable (MySQL 8 answers 1356 on the rest)
        foreach (DB::select('select table_name as n from information_schema.views where table_schema = ?', [$this->database]) as $view) {
            DB::select('select 1 from `' . $this->database . '`.`' . $view->n . '` limit 1');
            $this->addToAssertionCount(1);
        }

        // the route table of a base builds (route:list instantiates every controller: none may refuse while its feature is not there)
        [$routesCode, $routesOut] = $this->childArtisan(['route:list', '--json']);
        $this->assertSame(0, $routesCode, 'route:list on a base; last output: ' . substr($routesOut, -600));

        // every route of the base names a controller action that exists (route:list lets a controller that abort()s through, never a missing one)
        $table = json_decode(substr($routesOut, (int) strpos($routesOut, '[')), true);
        $this->assertIsArray($table, 'route:list --json answered a table');
        $missing = [];
        foreach ($table as $route) {
            $action = (string) ($route['action'] ?? '');
            if ($action === '' || $action === 'Closure' || ! str_contains($action, '\\')) {
                continue;
            }
            [$class, $method] = array_pad(explode('@', $action, 2), 2, '__invoke');
            // a dashboard data endpoint a feature registers is answered by the controller's __call (a server without the feature answers 404 there)
            if (! class_exists($class) || ! (method_exists($class, $method) || method_exists($class, '__call'))) {
                $missing[] = $action;
            }
        }
        $this->assertSame([], $missing, 'routes whose action does not exist');

        // the menu is the base's rows, and no feature switch was planted
        $schema = '`' . $this->database . '`';
        $rows = DB::select("select parent_id, title, uri from {$schema}.admin_menu");
        $sections = array_values(array_map(fn ($r) => $r->title, array_filter($rows, fn ($r) => (int) $r->parent_id === 0)));
        $leaves = array_values(array_map(fn ($r) => (string) $r->uri, array_filter($rows, fn ($r) => (int) $r->parent_id !== 0)));
        sort($sections);
        $want = self::BASE_SECTIONS;
        sort($want);
        $this->assertSame($want, $sections, 'the sections of a base install');
        $wantLeaves = self::BASE_LEAVES;
        sort($wantLeaves);
        sort($leaves);
        $this->assertSame($wantLeaves, $leaves, 'the menu rows of a base install');
        // no empty section: a root row with no page is a plain link (Dashboard) and has a uri; "Bans" is a page of Users, there is no Moderation or Other section
        $emptySections = [];
        foreach ($rows as $row) {
            if ((int) $row->parent_id === 0 && (string) $row->uri === '' && collect($rows)->where('parent_id', DB::selectOne("select id from {$schema}.admin_menu where parent_id = 0 and title = ?", [$row->title])->id)->isEmpty()) {
                $emptySections[] = $row->title;
            }
        }
        $this->assertSame([], $emptySections, 'a section with no page and no link');

        // the role screen of a base offers the base's groups only: no tab named for a feature's section (any section a feature adds).
        // The screen draws a gate under its category's tab (AuthController joins admin_permissions to role_categories), so a gate whose category has no row is never shown.
        $groups = array_values(array_unique(array_merge(
            array_map(fn ($r) => (string) $r->slug, DB::select("select slug from {$schema}.role_categories")),
            array_map(fn ($r) => (string) $r->category, DB::select("select distinct p.category from {$schema}.admin_permissions p join {$schema}.role_categories c on c.slug = p.category")),
        )));
        sort($groups);
        $this->assertSame(['Dashboard', 'Default App Screen Settings', 'Employees and Permissions', 'Notifications', 'System Settings', 'general', 'users'], $groups, 'the permission groups of a base install');
        $this->assertSame('Users', DB::selectOne("select p.title from {$schema}.admin_menu m join {$schema}.admin_menu p on p.id = m.parent_id where m.uri = 'bans'")->title ?? null, 'Bans sits under Users');
        $this->assertNotContains('Moderation', $sections);
        $this->assertNotContains('Other', $sections);
        $this->assertSame(0, (int) DB::selectOne("select count(*) as c from {$schema}.app_features")->c, 'a base plants no app_features row');

        // the NEXT deploy re-runs the seeders: the menu must be kept, not truncated and rebuilt
        $settingsId = (int) DB::selectOne("select id from {$schema}.admin_menu where parent_id = 0 and title = 'Settings'")->id;
        DB::statement("insert into {$schema}.admin_menu (parent_id, `order`, title, icon, uri, permission) values ({$settingsId}, 99, 'QA Planted Page', 'x', 'qa-planted-page', 'browse-settings')");
        $plantedId = (int) DB::selectOne("select id from {$schema}.admin_menu where uri = 'qa-planted-page'")->id;
        $roleId = (int) (DB::selectOne("select min(id) as i from {$schema}.admin_roles")->i ?? 0);
        if ($roleId > 0) {
            DB::statement("insert into {$schema}.admin_role_menu (role_id, menu_id) values ({$roleId}, {$plantedId})");
        }
        $before = array_map(fn ($r) => (int) $r->id, DB::select("select id from {$schema}.admin_menu order by id"));
        $bindingsBefore = (int) DB::selectOne("select count(*) as c from {$schema}.admin_role_menu")->c;
        [$reseedCode, $reseedOut] = $this->childArtisan(['db:seed', '--class=Database\Seeders\AdminMenuRebuildSeeder', '--force']);
        $this->assertSame(0, $reseedCode, 'the menu seeder ran again; output: ' . substr($reseedOut, -800));
        $after = array_map(fn ($r) => (int) $r->id, DB::select("select id from {$schema}.admin_menu order by id"));
        $this->assertSame($before, $after, 'a second seed on a base does not truncate the menu (ids would change)');
        $this->assertSame($bindingsBefore, (int) DB::selectOne("select count(*) as c from {$schema}.admin_role_menu")->c, 'the role bindings of the menu survive a second seed');

        $script = base_path('tests/Support/BaseOnlyProbe.php');
        [$probeCode, $probeOut] = $this->childArtisan(['tinker', '--execute=require ' . var_export($script, true) . ';']);
        $this->assertSame(0, $probeCode, 'the probe ran; output: ' . substr($probeOut, -1500));
        $this->assertSame(1, preg_match('/^RESULT:(.*)$/m', $probeOut, $m), 'the probe answered; output: ' . substr($probeOut, -1500));
        $result = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(200, $result['login'], 'e-mail sign-in on a base');
        $this->assertTrue($result['token']);

        $this->assertSame(200, $result['app_check_status'], 'app-check on a base');
        $this->assertSame([], $result['features'], 'a base alone answers no feature row: a row is in the answer only while a feature opened it (the app hides what has no open row)');

        $badCore = [];
        foreach ($result['core'] as $uri => $r) {
            if ($r['status'] !== 200) {
                $badCore[] = "{$uri} -> {$r['status']} {$r['body']}";
            }
        }
        $this->assertSame([], $badCore, "endpoints of the profile and sign-in that must answer 200 on a base:\n" . implode("\n", $badCore));

        $bad = [];
        foreach ($result['sweep'] as $uri => $r) {
            if ($r['status'] >= 500 && ! $r['local'] && ! in_array($uri, self::FIVE_HUNDRED_ALLOWED, true)) {
                $bad[] = "{$uri} -> {$r['status']} {$r['body']}";
            }
        }
        // 18 parameterless GET routes in a base alone (the feature routes the base files once held went to their features, and the audit removed
        // api/languages and api/search/history, which no screen called: 20 before); fewer than 18 means the sweep missed them
        $this->assertGreaterThanOrEqual(18, count($result['sweep']), 'the sweep reached the parameterless GET routes');
        $this->assertSame([], $bad, "GET api/ routes that fail with a server error on a base:\n" . implode("\n", $bad));

        $dash = [];
        foreach ($result['dashboard'] as $part => $status) {
            if ($status !== 200) {
                $dash[] = "{$part} -> {$status}";
            }
        }
        // the finance endpoints are a feature's (not part of a base alone): the base's own statistics are what is left
        $this->assertGreaterThan(3, count($result['dashboard']), 'the dashboard bundle was built');
        $this->assertSame([], $dash, "dashboard parts that fail on a base:\n" . implode("\n", $dash));

        // the number of a person on a base alone is his ID: no UID is drawn, none is asked for, the replies carry no public_id / base_id,
        // and a typed ID finds him
        $identity = $result['identity'];
        $this->assertFalse($identity['has_uid_part'], 'no UID add-on on a base alone');
        $this->assertNull($identity['raw_uid'], 'no UID is drawn for a new account');
        $this->assertNotNull($identity['id']);
        $this->assertSame((string) $identity['id'], (string) $identity['uid'], 'uid is the ID when there is no UID');
        $this->assertFalse($identity['public_id_key']);
        $this->assertFalse($identity['base_id_key']);
        $this->assertSame([(int) $identity['id']], $identity['found_by_id']);
        $this->assertFalse($identity['user_menu_has_uid_field'], 'the admin forms hold the ID only');

        // the admin's profile of a user is drawn from the base alone: nothing in it asks a feature that is not there (the badges' methods did, and it was a 500)
        $profile = [];
        foreach ($result['profile'] as $tab => $status) {
            if ($status !== 200) {
                $profile[] = "{$tab} -> {$status}";
            }
        }
        $this->assertCount(5, $result['profile'], 'the profile was drawn on every tab');
        $this->assertSame([], $result['module_sources'], "a base alone has nothing that comes from a module:
" . implode("
", $result['module_sources']));
        $this->assertSame([], $profile, "profile tabs that fail on a base:\n" . implode("\n", $profile));

        // the base's panel pages with USERS in the database: fifty people, soft-deleted accounts, bans, tickets, official messages. A fresh
        // base has no users and an empty table hides every eager load of a feature's table (/admin/users died on a base-only install with 50
        // users: a monthly counter table is a feature's). Every page answers 200 and none draws an exception box.
        $pages = [];
        foreach ($result['pages'] as $uri => $status) {
            if ($status !== 200) {
                $pages[] = "{$uri} -> {$status}";
            }
        }
        $this->assertSame(404, $result['send_page'], 'a base has no page to send a notification: the add-on brings it');
        $this->assertGreaterThanOrEqual(24, count($result['pages']), 'the probe opened every base page (24 today, 25 before the support tickets page went to customer_service in 19d01d431; a page that moves to a feature lowers this on purpose, in the same change)');
        $this->assertSame([], $pages, "base pages that fail with users in the database:\n" . implode("\n", $pages));
    }
}
