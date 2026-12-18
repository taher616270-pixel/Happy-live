<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Features\FeatureRegistry;
use App\Features\FeatureScreens;
use App\Features\PanelScreensRegistrar;
use App\Models\AppFeature;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * panel_screens `portal_only`: a screen of ONE position portal whose paths are that portal's own generic ones ('users', 'rooms') is
 * registered like any row but closes by its CONTROLLER, never by a path (a generic path would close the base's screen of that name).
 *
 *   - the registrar accepts it only in its one shape (no path, no guard_paths, one portal of region|country|bd|shipping, scope = that
 *     portal, classes under the module);
 *   - the guard refuses a request whose matched route belongs to a closed feature's portal controller, and only that;
 */
final class PortalOnlyScreensTest extends TestCase
{
    use DatabaseTransactions;

    private const CTL = 'Modules\\QaRooms\\Admin\\Controllers\\Screens\\PortalRoomsController';

    private function registrar(): PanelScreensRegistrar
    {
        return new PanelScreensRegistrar(FeatureRegistry::make());
    }

    private function item(array $over = []): array
    {
        return array_replace([
            'id' => 'region-probe',
            'scope' => 'region',
            'controller' => 'Modules\\QaPortals\\Region\\Http\\Controllers\\RoleController',
            'portal_only' => true,
            'portals' => ['region' => [['get', 'rooms', 'index']]],
        ], $over);
    }

    public function test_the_registrar_accepts_a_portal_only_screen_in_its_one_shape(): void
    {
        $this->assertSame([], $this->registrar()->problems([$this->item()], 'QaPortals'));
    }

    /** @return array<string, array{0: array<string,mixed>, 1: string}> */
    public static function badShapes(): array
    {
        return [
            'a path next to portal_only' => [['path' => 'rooms'], 'no path'],
            'guard_paths next to portal_only' => [['guard_paths' => ['rooms']], 'no path'],
            'two portals' => [['portals' => ['region' => [['get', 'rooms', 'index']], 'country' => [['get', 'rooms', 'index']]]], 'exactly one portal'],
            'the admin portal' => [['scope' => 'global', 'portals' => ['admin' => [['get', 'rooms', 'index']]]], "scope is its portal ('admin')"],
            'a scope that is not the portal' => [['scope' => 'country'], 'scope'],
            'legacy next to portal_only' => [['legacy' => true], 'cannot be legacy'],
            'portal_only false' => [['portal_only' => false, 'path' => 'rooms'], 'only true'],
            'a controller outside the module' => [['controller' => 'Modules\\QaRooms\\Admin\\Controllers\\RoomController'], 'must be under Modules\\QaPortals\\'],
        ];
    }

    #[DataProvider('badShapes')]
    public function test_the_registrar_refuses_every_other_shape(array $over, string $why): void
    {
        $problems = $this->registrar()->problems([$this->item($over)], 'QaPortals');

        $this->assertNotSame([], $problems, 'accepted: ' . json_encode($over));
        $this->assertStringContainsString($why, implode(' | ', $problems));
    }

    public function test_a_screen_without_portal_only_still_needs_its_path(): void
    {
        $item = $this->item(['portal_only' => null]);
        unset($item['portal_only']);

        $this->assertStringContainsString('path', implode(' | ', $this->registrar()->problems([$item], 'QaPortals')));
    }

    public function test_the_guard_closes_the_controller_of_a_closed_feature_and_only_that(): void
    {
        config(['feature_screens.features.zz_portal_only' => ['app_feature' => 'zz_portal_only', 'portal_controllers' => [self::CTL]]]);
        $screens = app(FeatureScreens::class);

        AppFeature::query()->updateOrCreate(['slug' => 'zz_portal_only'], ['name' => 'zz', 'status' => 0]);

        $this->assertSame('zz_portal_only', $screens->closedFeatureForController(self::CTL));
        $this->assertSame('zz_portal_only', $screens->closedFeatureForController('\\' . self::CTL), 'a leading backslash is the same class');
        $this->assertNull($screens->closedFeatureForController('Modules\\QaRooms\\Admin\\Controllers\\RoomController'), 'a base screen of the same name is not closed');
        $this->assertNull($screens->closedFeatureForController(null));

        AppFeature::query()->updateOrCreate(['slug' => 'zz_portal_only'], ['name' => 'zz', 'status' => 1]);

        $this->assertNull($screens->closedFeatureForController(self::CTL), 'open: nothing is closed');
    }

    public function test_a_request_to_a_closed_portal_only_route_answers_403_and_an_open_one_does_not(): void
    {
        config(['feature_screens.features.zz_portal_only' => ['app_feature' => 'zz_portal_only', 'portal_controllers' => [PortalOnlyProbe::class]]]);
        Route::middleware('web')->get('/zz-portal-only-probe', [PortalOnlyProbe::class, 'index']);
        Route::middleware('web')->get('/zz-other-probe', fn () => 'other');

        AppFeature::query()->updateOrCreate(['slug' => 'zz_portal_only'], ['name' => 'zz', 'status' => 0]);

        $this->get('/zz-portal-only-probe')->assertForbidden();
        $this->get('/zz-other-probe')->assertOk();

        AppFeature::query()->updateOrCreate(['slug' => 'zz_portal_only'], ['name' => 'zz', 'status' => 1]);

        $this->get('/zz-portal-only-probe')->assertOk();
    }

}

final class PortalOnlyProbe
{
    public function index(): string
    {
        return 'ok';
    }
}
