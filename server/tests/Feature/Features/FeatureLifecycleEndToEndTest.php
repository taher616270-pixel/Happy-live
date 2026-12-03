<?php

declare(strict_types=1);

namespace Modules\Zz6Life\Http\Controllers {
    /** a feature's screen controller, as a module ships it */
    class LogController
    {
        public function index()
        {
            return response('zz6 log page', 200);
        }
    }
}

namespace Tests\Feature\Features {
    use App\Features\FeatureInstaller;
    use App\Features\FeatureRegistry;
    use App\Features\FeatureRemover;
    use App\Features\PanelMenuGate;
    use App\Features\PanelScreensRegistrar;
    use Illuminate\Support\Facades\Artisan;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\Schema;
    use Modules\Zz6Life\Http\Controllers\LogController;
    use Tests\TestCase;

    /**
     * S6: one throw-away feature with a migration, a screen, a menu, a permission and a setting walks the whole
     * lifecycle - plan, apply, open, serve, remove, install again - and every promise of "install and remove by one
     * command" is checked against the database and the router, not against the code that makes it.
     *
     * No DatabaseTransactions: the migration creates a table (DDL commits), so tearDown deletes every row and drops
     * the table by name.
     */
    final class FeatureLifecycleEndToEndTest extends TestCase
    {
        private const SLUG = 'zz6life';
        private const TABLE = 'f_zz6life__log';
        private const MIGRATION = '2026_10_18_900000_create_zz6life_tables';

        private string $root;

        protected function setUp(): void
        {
            parent::setUp();
            Cache::flush();
            PanelMenuGate::useDefault(null);
            $this->root = sys_get_temp_dir() . '/feature-lifecycle-' . bin2hex(random_bytes(5));
            mkdir($this->root . '/Modules/Zz6Life/Database/Migrations', 0777, true);
            file_put_contents($this->root . '/modules_statuses.json', '{}');
            file_put_contents($this->root . '/Modules/Zz6Life/feature.json', json_encode([
                'contract' => '2.1', 'slug' => self::SLUG, 'kind' => 'feature', 'version' => '1.0.0',
                'name' => ['key' => 'zz6life::feature.name'], 'description' => ['key' => 'zz6life::feature.description'],
                'app_switch' => self::SLUG,
                'slots' => [
                    'panel_screens' => [[
                        'id' => 'zz6-log', 'path' => 'zz6-log', 'controller' => LogController::class, 'scope' => 'global',
                        'portals' => ['admin' => [['get', 'zz6-log', 'index', 'zz6.log.index']]],
                    ]],
                    'panel_menu' => [['title' => 'ZZ6 Life', 'icon' => 'fa-flask', 'children' => [
                        ['title' => 'ZZ6 Log', 'screen' => 'zz6-log', 'permission' => 'zz6life.log.view'],
                        ['title' => 'ZZ6 Tools', 'uri' => 'zz6-tools', 'permission' => 'zz6life.log.view'],
                    ]]],
                    'panel_permissions' => [['key' => 'zz6life.log.view', 'default_positions' => ['admin']]],
                    'panel_settings' => [['key' => 'keep_days', 'type' => 'int', 'default' => 30]],
                    'data' => ['tables' => [self::TABLE]],
                ],
            ]));
            \Tests\Support\FeatureFixture::complete($this->root . '/Modules/Zz6Life');
            mkdir($this->root . '/Modules/Zz6Life/Http/Controllers', 0777, true);
            file_put_contents($this->root . '/Modules/Zz6Life/Http/Controllers/LogController.php', "<?php

namespace Modules\Zz6life\Http\Controllers;

class LogController
{
}
");
            file_put_contents($this->root . '/Modules/Zz6Life/Database/Migrations/' . self::MIGRATION . '.php', "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n        if (! Schema::hasTable('" . self::TABLE . "')) {\n            Schema::create('" . self::TABLE . "', function (Blueprint \$t) { \$t->id(); \$t->unsignedBigInteger('user_id')->index(); });\n        }\n    }\n\n    public function down(): void\n    {\n        Schema::dropIfExists('" . self::TABLE . "');\n    }\n};\n");
        }

        protected function tearDown(): void
        {
            PanelMenuGate::useDefault(null);
            $perm = DB::table('admin_permissions')->where('slug', 'like', self::SLUG . '.%')->pluck('id');
            DB::table('permission_types')->whereIn('permission_id', $perm)->delete();
            DB::table('admin_role_permissions')->whereIn('permission_id', $perm)->delete();
            DB::table('admin_permissions')->whereIn('id', $perm)->delete();
            DB::table('admin_menu')->where('uri', 'like', 'zz6-%')->delete();
            DB::table('admin_menu')->where('title', 'ZZ6 Life')->delete();
            DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
            DB::table('settings')->where('key', 'like', 'feature.' . self::SLUG . '.%')->delete();
            DB::table('app_features')->where('slug', self::SLUG)->delete();
            DB::table('migrations')->where('migration', self::MIGRATION)->delete();
            Schema::dropIfExists(self::TABLE);
            Cache::forget('app_feature_status_' . self::SLUG);
            $this->rm($this->root);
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

        private function installer(): FeatureInstaller
        {
            return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
        }

        private function remove(): array
        {
            return (new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json'))->apply(self::SLUG, false);
        }

        private function registrar(): PanelScreensRegistrar
        {
            return new PanelScreensRegistrar(new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json'));
        }

        private function gate(): PanelMenuGate
        {
            PanelMenuGate::useDefault(null);

            return new PanelMenuGate($this->root . '/Modules', $this->root . '/modules_statuses.json');
        }

        /** every row the feature owns, by kind: the numbers that must not move on a second install */
        private function footprint(): array
        {
            return [
                'menu' => DB::table('admin_menu')->where('uri', 'like', 'zz6-%')->count() + DB::table('admin_menu')->where('title', 'ZZ6 Life')->count(),
                'permissions' => DB::table('admin_permissions')->where('slug', 'like', self::SLUG . '.%')->count(),
                'settings' => DB::table('settings')->where('key', 'like', 'feature.' . self::SLUG . '.%')->count(),
                'records' => DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
                'migration_rows' => DB::table('migrations')->where('migration', self::MIGRATION)->count(),
                'switch_rows' => DB::table('app_features')->where('slug', self::SLUG)->count(),
            ];
        }

        private function modules(): array
        {
            return json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
        }

        public function test_plan_apply_open_serve_remove_and_install_again(): void
        {
            // ---- plan: reads, writes nothing
            $plan = $this->installer()->plan(self::SLUG);
            $this->assertSame([], $plan['errors']);
            $this->assertSame([self::MIGRATION], $plan['steps'][self::SLUG]['migrations']);
            $this->assertFalse(Schema::hasTable(self::TABLE), 'planning runs no migration');
            $this->assertSame(['menu' => 0, 'permissions' => 0, 'settings' => 0, 'records' => 0, 'migration_rows' => 0, 'switch_rows' => 0], $this->footprint());
            $this->assertSame('{}', file_get_contents($this->root . '/modules_statuses.json'));

            // ---- apply: the table, the module, a CLOSED switch, and every panel row the feature declares
            $this->installer()->apply($plan);
            $this->assertTrue(Schema::hasTable(self::TABLE));
            $this->assertTrue($this->modules()['Zz6Life']);
            $this->assertSame(0, (int) DB::table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
            $installed = $this->footprint();
            $this->assertSame(['menu' => 3, 'permissions' => 1, 'settings' => 1, 'records' => 5, 'migration_rows' => 1, 'switch_rows' => 1], $installed);
            $this->assertSame('30', DB::table('settings')->where('key', 'feature.zz6life.keep_days')->value('value'));
            $page = DB::table('admin_menu')->where('uri', 'zz6-log')->first();
            $this->assertSame('zz6life.log.view', $page->permission, 'the menu row asks for the permission the feature declared');

            // ---- open and serve: the screen answers while the switch is on
            Artisan::call('feature:open', ['slugs' => [self::SLUG]]);
            Cache::forget('app_feature_status_' . self::SLUG);
            $this->registrar()->apply($this->app['config']);
            Route::group(['prefix' => 'admin'], fn () => Route::get('zz6-log', [LogController::class, 'index']));
            $this->app['router']->getRoutes()->refreshNameLookups();
            $this->get('/admin/zz6-log')->assertOk()->assertSee('zz6 log page');
            $this->assertFalse($this->gate()->hides((array) $page), 'an open, enabled feature shows its menu rows');
            DB::table(self::TABLE)->insert([['user_id' => 7], ['user_id' => 8]]);

            // ---- remove: closes, detaches, takes its panel rows away, deletes no data
            $removed = $this->remove();
            $this->assertSame([self::SLUG], $removed['removed']);
            Cache::forget('app_feature_status_' . self::SLUG);
            $this->assertTrue(Schema::hasTable(self::TABLE), 'the table survives');
            $this->assertSame(2, DB::table(self::TABLE)->count(), 'and so does its data');
            $this->assertFalse($this->modules()['Zz6Life'], 'the module is switched off');
            $this->assertSame(0, (int) DB::table('app_features')->where('slug', self::SLUG)->value('status'));
            $this->get('/admin/zz6-log')->assertForbidden();
            // the panel rows go with the feature (menu rows, their records, the permission and its record); what the feature kept or the owner set stays
            $this->assertSame(
                ['menu' => 0, 'permissions' => 0, 'settings' => 1, 'records' => 1, 'migration_rows' => 1, 'switch_rows' => 1],
                $this->footprint(),
                'remove deletes the panel rows it planted and nothing else: the setting, the migration record and the switch stay'
            );
            $this->assertSame([['kind' => 'setting', 'ref_key' => 'feature.zz6life.keep_days']], DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->get(['kind', 'ref_key'])->map(fn ($r) => (array) $r)->all(), 'only the record of the setting is left');

            // ---- next boot: a disabled module adds no screen at all (its URL is a 404, as if it never existed)
            $out = $this->registrar()->compose([], []);
            $this->assertSame([], $out['screens']);
            $this->assertSame([], $out['features']);

            // ---- install again: no migration, no DROP, no new rows, the data is still there, the menu is back
            $again = $this->installer()->plan(self::SLUG);
            $this->assertSame([], $again['errors']);
            $this->assertSame([], $again['steps'][self::SLUG]['migrations'], 'nothing pending: the migration is Ran');
            $this->installer()->apply($again);
            $this->assertTrue($this->modules()['Zz6Life']);
            $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
            $this->assertSame(2, DB::table(self::TABLE)->count(), 'and drops nothing');
            $this->assertSame(0, (int) DB::table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
            $this->assertTrue($this->gate()->hides((array) DB::table('admin_menu')->where('uri', 'zz6-log')->first()), 'a closed switch keeps the menu rows out of the sidebar');
            \App\Models\AppFeature::where('slug', self::SLUG)->first()->update(['status' => 1]);
            $this->assertFalse($this->gate()->hides((array) DB::table('admin_menu')->where('uri', 'zz6-log')->first()), 'the menu rows are visible again once the switch is opened');
        }

    }
}
