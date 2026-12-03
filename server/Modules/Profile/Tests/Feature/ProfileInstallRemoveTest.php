<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The profile feature as a feature, through the REAL commands on an empty server (the pattern of SocialInstallRemoveTest).
 *
 * A scratch database is cloned from the test database's structure (every base table, no
 * migration row of the module); feature:install creates both tables and a CLOSED switch, feature:remove keeps every table and row,
 * a second install adds nothing. And the guard of the base: with the module OFF the sign-in, the user card and my-data still answer
 * 200, the profile endpoints are gone (404), and my-data carries no `extensions`.
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class ProfileInstallRemoveTest extends TestCase
{
    private const SLUG = 'profile';

    private const TABLES = ['profiles', 'profile_gallaries', 'follows', 'profile_visitors', 'social_blocks', 'countries'];

    private string $scratch;

    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_so';
        $this->dir = sys_get_temp_dir() . '/profile-trial-' . bin2hex(random_bytes(4));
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
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Profile/Database/Migrations/*.php')) ?: []);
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
            if (in_array($table, [...self::TABLES, 'profile_user_likes', 'profile_user_ignores'], true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->mine()) . "'";
        foreach (['migrations' => "migration NOT IN ({$in})", 'admin_roles' => '1=1', 'admin_menu' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . self::SLUG . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.so' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('so');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Profile' => false]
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
        ], null, 600);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** @return array<string,bool> */
    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('so')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    /** the routes of every part of the profile (the profile page and photo, the follow graph, the country) that this server answers */
    private const ROUTES = [
        'profile/get/{id}', 'update-user-image/{image_id}',
        'relations', 'relations/follow', 'relations/un-follow', 'relations/blocked', 'relations/block', 'relations/unblock', 'profile/visitors', 'search/user-friends',
        'me/country', 'countries', 'countries/change-request', 'search/countries',
    ];

    /** @return list<string> which of ROUTES this server has */
    private function routesPresent(): array
    {
        [, $out] = $this->runArtisan(['route:list', '--json']);
        $rows = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($rows, 'route:list did not answer: ' . $out);
        $have = [];
        foreach (self::ROUTES as $route) {
            foreach ($rows as $row) {
                if (str_ends_with((string) $row['uri'], '/' . $route) || $row['uri'] === $route) {
                    $have[] = $route;
                    break;
                }
            }
        }

        return $have;
    }

    private function footprint(): array
    {
        $c = DB::connection('so');

        return [
            'ran' => $c->table('migrations')->whereIn('migration', $this->mine())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('so');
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
        $this->assertSame($all, $this->tables());
        $installed = $this->footprint();
        $this->assertSame(count($this->mine()), $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Profile']);
        $this->assertSame(self::ROUTES, $this->routesPresent(), 'one install gives every route of every part of the profile');
        $this->assertGreaterThan(0, $c->table('countries')->count(), 'the install seeds the world countries');
        foreach (['profile.browse-country-settings', 'profile.edit-country-settings'] as $permission) {
            $this->assertTrue($c->table('admin_permissions')->where('slug', $permission)->exists(), "{$permission} is planted by the install");
        }
        $this->assertSame(2, $c->table('notification_templates')->whereIn('key', ['profile.follow', 'profile.visit_profile'])->where('feature_slug', self::SLUG)->count());
        $this->assertSame(0, $c->table('notification_templates')->where('key', 'profile.follow_back')->count(), 'the retired template is not planted');
        $this->assertSame(0, $c->table('app_features')->whereIn('slug', ['social', 'user_uid', 'personal_data'])->count(), 'no add-on rows: the profile is the one switch');

        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $c->statement('SET FOREIGN_KEY_CHECKS=0');

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--cascade', '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint());
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Profile']);
        $this->assertSame([], $this->routesPresent(), 'removed: no route of the profile answers');
        $this->assertSame($all, $this->tables(), 'removed: every table and its rows stay');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        [, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }

    public function test_the_base_keeps_answering_with_the_module_off_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('so');

        $now = now();
        $meId = (int) $c->table('users')->insertGetId([
            'name' => 'menna', 'uid' => 'ms-' . bin2hex(random_bytes(4)),
            'password' => \Illuminate\Support\Facades\Hash::make('Correct-Horse-1'), 'status' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $otherId = (int) $c->table('users')->insertGetId([
            'name' => 'other', 'uid' => 'mo-' . bin2hex(random_bytes(4)),
            'password' => \Illuminate\Support\Facades\Hash::make('x'), 'status' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $answers = $this->runScript($meId, [
            ['GET', '/api/users/' . $otherId],
            ['GET', '/api/my-data'],
            ['GET', '/api/profile/get/' . $otherId],
            ['POST', '/api/profile/update', json_encode(['name' => 'x'])],
            ['POST', '/api/profile/notification-id', json_encode(['notification_id' => 'x'])],
            ['POST', '/api/profile/liked', json_encode(['user_id' => $otherId])],
            ['POST', '/api/profile/ignored', json_encode(['user_id' => $otherId])],
            ['GET', '/api/profile/users'],
            ['GET', '/api/relations'],
            ['POST', '/api/relations/follow', json_encode(['user_id' => $otherId])],
            ['GET', '/api/profile/visitors'],
            ['GET', '/api/me/country'],
        ]);

        $this->assertSame(200, $answers[1]['status'], $answers[1]['body']);
        $this->assertSame(404, $answers[2]['status'], 'the profile page is this feature\'s: ' . $answers[2]['body']);
        $this->assertArrayNotHasKey('extensions', json_decode($answers[1]['body'], true)['data'], 'no profile feature: nothing fills the extensions');

        // the name is edited by the base's own profile/update: it answers without the feature
        $this->assertSame(200, $answers[3]['status'], $answers[3]['body']);

        $this->assertSame(200, $answers[4]['status'], $answers[4]['body']);

        foreach (array_slice($answers, 5) as $i => $a) {
            $this->assertSame(404, $a['status'], 'profile endpoint #' . $i . ' does not exist without the feature: ' . $a['body']);
        }
    }

    /**
     * A server that had social, user_uid and personal_data installed and open (profile 1.x): the tables, the users, the follows and the
     * profile rows exist, the three add-ons have their switch rows, their installed-features entries and the social.* notification rows.
     * `feature:install profile --apply` (profile 2.0.0) keeps every row of data and forgets only the three registrations.
     */
    public function test_a_server_with_the_three_addons_upgrades_to_the_one_profile_and_keeps_its_data(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('so');
        $c->statement('SET FOREIGN_KEY_CHECKS=0');
        $retire = '2026_11_01_100000_retire_the_folded_addons';
        foreach (self::TABLES as $t) {
            $c->statement('CREATE TABLE `' . $t . '` LIKE `' . $this->source . '`.`' . $t . '`');
        }
        foreach (array_diff($this->mine(), [$retire, '2026_11_02_110000_remove_the_country_settings_menu_leaf', '2026_11_03_130000_remove_the_follow_back_notification']) as $m) {
            $c->table('migrations')->insert(['migration' => $m, 'batch' => 1]);
        }
        $c->table('countries')->insert(['id' => 5, 'name' => 'Egypt', 'iso' => 'EG'] + array_intersect_key(
            (array) DB::table('countries')->first() ?: [], ['name_ar' => 1]
        ));
        $now = now();
        $a = (int) $c->table('users')->insertGetId(['name' => 'old-a', 'uid' => 'u-a-' . bin2hex(random_bytes(3)), 'country_id' => 5, 'password' => 'x', 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $b = (int) $c->table('users')->insertGetId(['name' => 'old-b', 'uid' => 'u-b-' . bin2hex(random_bytes(3)), 'password' => 'x', 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $uidA = (string) $c->table('users')->where('id', $a)->value('uid');
        $c->table('follows')->insert(['user_id' => $a, 'followed_user_id' => $b, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $c->table('profiles')->insert(['user_id' => $a, 'birthday' => '1999-05-17', 'created_at' => $now, 'updated_at' => $now]);
        foreach (['profile', 'social', 'user_uid', 'personal_data'] as $slug) {
            $c->table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'name_ar' => $slug, 'status' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $c->table('notification_templates')->where('key', 'like', 'profile.follow%')->orWhere('key', 'profile.visit_profile')->delete();
        foreach (['follow', 'follow_back', 'visit_profile'] as $event) {
            $c->table('notification_templates')->insert(['key' => 'social.' . $event, 'audience' => 'user', 'channels' => 'push', 'feature_slug' => 'social', 'title' => 'admin text ' . $event, 'body' => 'b']);
        }
        // the personal_data add-on planted its two country permissions under its own name; a role holds the browse one
        $c->table('admin_permissions')->where('slug', 'like', '%country-settings')->delete();
        $roleId = (int) $c->table('admin_roles')->insertGetId(['name' => 'country-viewer', 'slug' => 'country-viewer', 'created_at' => $now, 'updated_at' => $now]);
        $oldPermission = [];
        foreach (['browse', 'edit'] as $kind) {
            $oldPermission[$kind] = (int) $c->table('admin_permissions')->insertGetId(['name' => $kind . ' country (old)', 'slug' => 'personal_data.' . $kind . '-country-settings', 'category' => 'users', 'created_at' => $now, 'updated_at' => $now]);
        }
        $c->table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $oldPermission['browse'], 'created_at' => $now, 'updated_at' => $now]);
        $c->table('admin_menu')->where('uri', 'like', '%country-settings')->orWhere('uri', 'personal-data/settings')->delete();
        $menuId = (int) $c->table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 99, 'title' => 'Country settings', 'icon' => 'fa-globe', 'uri' => 'personal-data/settings', 'permission' => 'personal_data.browse-country-settings', 'created_at' => $now, 'updated_at' => $now]);

        $statuses = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge($statuses, ['Profile' => true, 'Social' => true, 'UserUid' => true, 'PersonalData' => true])));
        file_put_contents($this->dir . '/modules_statuses_versions.json', json_encode(['profile' => '1.0.62', 'social' => '1.0.59', 'user_uid' => '1.0.8', 'personal_data' => '1.1.4']));
        $c->statement('SET FOREIGN_KEY_CHECKS=1');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);

        $this->assertSame($uidA, $c->table('users')->where('id', $a)->value('uid'), 'the uid stays');
        $this->assertSame(5, (int) $c->table('users')->where('id', $a)->value('country_id'), 'the country stays');
        $this->assertSame('1999-05-17', substr((string) $c->table('profiles')->where('user_id', $a)->value('birthday'), 0, 10), 'the date of birth stays');
        $this->assertSame(1, $c->table('follows')->where('user_id', $a)->where('followed_user_id', $b)->count(), 'the follow stays');
        $this->assertSame(0, $c->table('app_features')->whereIn('slug', ['social', 'user_uid', 'personal_data'])->count(), 'the three switch rows are gone');
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->where('status', 1)->count(), 'the profile switch is untouched (open)');
        $modules = json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true);
        $this->assertArrayNotHasKey('Social', $modules);
        $this->assertArrayNotHasKey('UserUid', $modules);
        $this->assertArrayNotHasKey('PersonalData', $modules);
        $this->assertTrue($modules['Profile']);
        $versions = json_decode((string) file_get_contents($this->dir . '/modules_statuses_versions.json'), true);
        $this->assertSame([], array_values(array_intersect(array_keys($versions), ['social', 'user_uid', 'personal_data'])), 'no add-on entry in the installed versions');
        $this->assertSame(2, $c->table('notification_templates')->whereIn('key', ['profile.follow', 'profile.visit_profile'])->where('feature_slug', self::SLUG)->where('title', 'like', 'admin text %')->count(), 'the renamed notifications keep the admin texts');
        $this->assertSame(0, $c->table('notification_templates')->where('key', 'profile.follow_back')->count(), 'the retired follow-back row is removed, its copy kept');
        $this->assertSame(1, $c->table('f_profile__follow_back_template_backup')->count());
        $this->assertSame(0, $c->table('notification_templates')->where('key', 'like', 'social.%')->count());
        $this->assertSame(0, $c->table('admin_permissions')->where('slug', 'like', 'personal_data.%')->count(), 'no permission keeps the old add-on name');
        foreach (['browse', 'edit'] as $kind) {
            $this->assertSame($oldPermission[$kind], (int) $c->table('admin_permissions')->where('slug', 'profile.' . $kind . '-country-settings')->value('id'), "the {$kind} permission is the same row, renamed");
            $this->assertSame(1, $c->table('admin_permissions')->where('slug', 'profile.' . $kind . '-country-settings')->count());
        }
        $this->assertSame(1, $c->table('admin_role_permissions')->where('role_id', $roleId)->where('permission_id', $oldPermission['browse'])->count(), 'the role keeps its grant after the rename');
        $this->assertSame(0, $c->table('admin_menu')->where('uri', 'personal-data/settings')->count(), 'no menu row keeps the old page path');
        $this->assertSame(0, $c->table('admin_menu')->where('uri', 'profile/country-settings')->count(), 'the country settings are a tab of Account Settings: no menu row keeps the page');
        $this->assertSame(0, $c->table('admin_menu')->where('id', $menuId)->count());


        [$code] = $this->runArtisan(['feature:catalogue', self::SLUG]);
        $this->assertSame(0, $code, 'the profile is a catalogue name');
        foreach (['social', 'user_uid', 'personal_data'] as $addon) {
            [$code, $out] = $this->runArtisan(['feature:catalogue', $addon]);
            $this->assertNotSame(0, $code, "{$addon} is not a catalogue name: " . $out);
        }
    }

    /**
     * @param  list<array{0:string,1:string,2?:string}>  $requests
     * @return list<array{status:int,body:string}>
     */
    private function runScript(int $userId, array $requests): array
    {
        $args = [];
        foreach ($requests as $r) {
            $args[] = $r[0];
            $args[] = $r[1];
            if (isset($r[2])) {
                $args[] = $r[2];
            }
        }
        $p = new Process(array_merge([PHP_BINARY, base_path('Modules/Profile/Tests/Fixtures/social/requests-through-the-http-kernel.php'), (string) $userId, 'dev-' . bin2hex(random_bytes(3))], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 600);
        $p->run();
        $out = (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput());
        $decoded = json_decode(trim(strrchr("\n" . trim($out), "\n") ?: ''), true);
        $this->assertIsArray($decoded, 'the script did not answer: ' . $out . $p->getErrorOutput());

        return $decoded;
    }
}
