<?php

declare(strict_types=1);

namespace Modules\ZzPanel\Http\Controllers {
    /** a feature's screen controller, as a module ships it */
    class ZzThingController
    {
        public function index()
        {
            return response('zz index', 200);
        }

        public function export()
        {
            return response('zz export', 200);
        }

        public function show($id)
        {
            return response('zz ' . $id, 200);
        }
    }
}

namespace Tests\Feature\Features {
    use App\Features\FeatureContract;
    use App\Features\FeaturePortals;
    use App\Features\FeatureRegistry;
    use App\Features\FirstPartyCatalogue;
    use App\Features\PanelScreensRegistrar;
    use App\Models\AppFeature;
    use App\Providers\PortalRouteServiceProvider;
    use App\Support\Routing\PortalScreens;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Routing\Route as RouteObject;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Route;
    use Modules\ZzPanel\Http\Controllers\ZzThingController;
    use Tests\TestCase;

    /**
     * S5: a feature's `panel_screens` slot is registered into config/portal_screens.php and config/feature_screens.php
     * at boot - only while the feature is enabled - with exactly the uris, names and middleware the registry grammar
     * gives a hand-written row. PortalRouteTablesGoldenTest (untouched, no real feature declares panel_screens yet)
     * stays green: this class proves the new path on a throw-away module.
     */
    final class PanelScreensRegistrarTest extends TestCase
    {
        use DatabaseTransactions;

        private const CONTROLLER = ZzThingController::class;

        private string $root;

        protected function setUp(): void
        {
            parent::setUp();
            $this->root = sys_get_temp_dir() . '/panel-screens-' . bin2hex(random_bytes(5));
            mkdir($this->root . '/Modules', 0777, true);
            file_put_contents($this->root . '/modules_statuses.json', '{}');
        }

        protected function tearDown(): void
        {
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

        /** @return array<string, mixed> one valid item; every test bends exactly one thing */
        private function item(array $over = []): array
        {
            return array_merge([
                'id' => 'zz-things',
                'path' => 'zz-things',
                'controller' => self::CONTROLLER,
                'scope' => 'global',
                'portals' => ['admin' => [
                    ['get', 'zz-things', 'index', 'zz.things.index'],
                    ['get', 'zz-things/export', 'export', 'zz.things.export', null, ['middleware' => ['throttle:5,1']]],
                    ['get', 'zz-things/{id}', 'show', 'zz.things.show', null, ['where' => ['id' => '[0-9]+']]],
                ]],
                'actions' => [],
                'models' => [],
            ], $over);
        }

        private function module(string $dir, string $slug, array $items, bool $enabled = true, array $extra = []): void
        {
            mkdir($this->root . "/Modules/{$dir}", 0777, true);
            file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode(array_merge([
                'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
                'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
                'app_switch' => $slug,
                'slots' => ['panel_screens' => $items],
            ], $extra)));
            $statuses = json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
            $statuses[$dir] = $enabled;
            file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));
        }

        private function registrar(): PanelScreensRegistrar
        {
            return new PanelScreensRegistrar(new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json'));
        }

        public function test_a_closed_switch_refuses_the_screen_with_403_and_an_open_one_serves_it(): void
        {
            $this->module('ZzPanel', 'zz_panel', [$this->item()]);
            $this->registrar()->apply($this->app['config']);
            Route::group(['prefix' => 'admin'], fn () => Route::get('zz-things', [self::CONTROLLER, 'index']));
            $this->app['router']->getRoutes()->refreshNameLookups();

            $this->setSwitch('zz_panel', 1);
            $this->get('/admin/zz-things')->assertOk()->assertSee('zz index');

            $this->setSwitch('zz_panel', 0);
            $this->get('/admin/zz-things')->assertForbidden();
            $this->get('/admin/zz-things/7')->assertForbidden();
        }

        /** a vocabulary in which the catalogue's feature `zz_host` provides the portal `region` (or, with $hosted false, nobody does) */
        private function registrarWithPortals(bool $hosted): PanelScreensRegistrar
        {
            @mkdir($this->root . '/Host/ZzHost', 0777, true);
            file_put_contents($this->root . '/Host/ZzHost/feature.json', json_encode(['provides' => ['portals' => ['region']]]));
            $catalogue = new FirstPartyCatalogue($hosted ? ['zz_host' => ['module' => 'ZzHost', 'sha256' => null]] : []);

            return new PanelScreensRegistrar(
                new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json'),
                new FeaturePortals($catalogue, $this->root . '/Host'),
            );
        }

        private function regionScreen(): array
        {
            return $this->item(['id' => 'zz-region', 'scope' => 'region', 'portals' => ['region' => [['get', 'zz-things', 'index', 'zz.region.index']]]]);
        }

        public function test_a_screen_of_a_portal_nobody_provides_is_not_registered_and_appears_when_the_portal_does(): void
        {
            $this->module('ZzPanel', 'zz_panel', [$this->item(), $this->regionScreen()]);

            $without = $this->registrarWithPortals(false);
            $this->assertSame([], $without->failed());
            $composed = $without->compose([], []);
            $this->assertSame([], $without->failed());
            $this->assertArrayHasKey('zz-things', $composed['screens'], 'the global screen of the same feature stays');
            $this->assertArrayNotHasKey('zz-region', $composed['screens'], 'no portal, no route table row, so the URL is 404');
            $this->assertNotContains('zz-region', array_keys($composed['features']['zz_panel']['screens'] ?? []));

            $with = $this->registrarWithPortals(true)->compose([], []);
            $this->assertArrayHasKey('zz-region', $with['screens'], 'the portal arrived: the screen is there without installing again');
        }

        public function test_a_feature_with_only_a_waiting_screen_registers_nothing(): void
        {
            $this->module('ZzPanel', 'zz_panel', [$this->regionScreen()]);
            $r = $this->registrarWithPortals(false);
            $this->assertSame(['screens' => [], 'features' => []], $r->compose([], []));
            $this->assertSame([], $r->failed());
        }

        public function test_a_malformed_scope_still_fails_the_feature(): void
        {
            $this->module('ZzPanel', 'zz_panel', [$this->item(['scope' => 'Re gion'])]);
            $r = $this->registrarWithPortals(true);
            $r->compose([], []);
            $this->assertArrayHasKey('zz_panel', $r->failed());
        }

        public function test_the_contract_warns_about_a_portal_nobody_provides_and_does_not_fail(): void
        {
            $this->module('ZzPanel', 'zz_panel', [$this->item(), $this->item(['id' => 'zz-typo', 'scope' => 'regoin', 'portals' => ['regoin' => [['get', 'b', 'index', 'zz.typo']]]]), $this->item(['id' => 'zz-own', 'scope' => 'zzown', 'portals' => ['zzown' => [['get', 'a', 'index', 'zz.own']]]])], true, ['provides' => ['portals' => ['zzown']]]);
            $item = (new FeatureContract($this->root . '/Modules', $this->root))->inspect('ZzPanel')['items']['portals'];

            $this->assertFalse($item['required'], 'a warning, never a failure');
            $this->assertSame('missing', $item['status']);
            $this->assertCount(1, $item['findings'], "only the typo: the feature's own provides.portals and the catalogue's are known");
            $this->assertStringContainsString("'regoin'", $item['findings'][0]['message']);
        }

        private function setSwitch(string $slug, int $status): void
        {
            AppFeature::query()->updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => $status]);
            Cache::forget("app_feature_status_{$slug}");
        }

    }
}
