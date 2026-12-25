<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Features\FeatureRegistry;
use App\Features\FeatureScreens;
use App\Features\PanelScreensRegistrar;
use App\Models\AppFeature;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * panel_screens `portal_only`: a screen of ONE position portal whose paths are that portal's own generic ones ('users', 'rooms') is
 * registered like any row but closes by its CONTROLLER, never by a path (a generic path would close the base's screen of that name).
 *
 *   - the registrar accepts it only in its one shape (no path, no guard_paths, one portal of region|country|bd|shipping, scope = that
 *     portal, classes under the module);
 *   - the guard refuses a request whose matched route belongs to a closed feature's portal controller, and only that;
 *   - the admin positions feature declares its portal screens this way and keeps every one of them.
 */
final class PortalOnlyScreensTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    private const CTL = 'Modules\\VoiceRooms\\Admin\\Controllers\\Screens\\PortalRoomsController';

    private function registrar(): PanelScreensRegistrar
    {
        return new PanelScreensRegistrar(FeatureRegistry::make());
    }

    private function item(array $over = []): array
    {
        return array_replace([
            'id' => 'region-probe',
            'scope' => 'region',
            'controller' => 'Modules\\AdminPositions\\Region\\Http\\Controllers\\RoleController',
            'portal_only' => true,
            'portals' => ['region' => [['get', 'rooms', 'index']]],
        ], $over);
    }

    public function test_the_registrar_accepts_a_portal_only_screen_in_its_one_shape(): void
    {
        $this->assertSame([], $this->registrar()->problems([$this->item()], 'AdminPositions'));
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
            'a controller outside the module' => [['controller' => 'Modules\\VoiceRooms\\Admin\\Controllers\\RoomController'], 'must be under Modules\\AdminPositions\\'],
        ];
    }

    #[DataProvider('badShapes')]
    public function test_the_registrar_refuses_every_other_shape(array $over, string $why): void
    {
        $problems = $this->registrar()->problems([$this->item($over)], 'AdminPositions');

        $this->assertNotSame([], $problems, 'accepted: ' . json_encode($over));
        $this->assertStringContainsString($why, implode(' | ', $problems));
    }

    public function test_a_screen_without_portal_only_still_needs_its_path(): void
    {
        $item = $this->item(['portal_only' => null]);
        unset($item['portal_only']);

        $this->assertStringContainsString('path', implode(' | ', $this->registrar()->problems([$item], 'AdminPositions')));
    }

    public function test_the_guard_closes_the_controller_of_a_closed_feature_and_only_that(): void
    {
        config(['feature_screens.features.zz_portal_only' => ['app_feature' => 'zz_portal_only', 'portal_controllers' => [self::CTL]]]);
        $screens = app(FeatureScreens::class);

        AppFeature::query()->updateOrCreate(['slug' => 'zz_portal_only'], ['name' => 'zz', 'status' => 0]);

        $this->assertSame('zz_portal_only', $screens->closedFeatureForController(self::CTL));
        $this->assertSame('zz_portal_only', $screens->closedFeatureForController('\\' . self::CTL), 'a leading backslash is the same class');
        $this->assertNull($screens->closedFeatureForController('Modules\\VoiceRooms\\Admin\\Controllers\\RoomController'), 'a base screen of the same name is not closed');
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

    #[Group('needs:AdminPositions')]
    public function test_closing_admin_positions_closes_its_admin_reward_screens(): void
    {
        $this->requireFeatures('AdminPositions');
        AppFeature::query()->updateOrCreate(['slug' => 'admin_positions'], ['name' => 'admin_positions', 'status' => 0]);

        $screens = app(FeatureScreens::class);
        $this->assertSame('admin_positions', $screens->closedFeatureForPath('admin/admin-rewards'));
        $this->assertSame('admin_positions', $screens->closedFeatureForPath('admin/admin-rewards-histories/5'));
        $this->assertNull($screens->closedFeatureForPath('admin/users'), 'a base screen stays open');

        AppFeature::query()->updateOrCreate(['slug' => 'admin_positions'], ['name' => 'admin_positions', 'status' => 1]);
        $this->assertNull($screens->closedFeatureForPath('admin/admin-rewards'));
    }

    #[Group('needs:AdminPositions')]
    public function test_admin_positions_declares_its_portal_screens_this_way_and_none_is_lost(): void
    {
        $this->requireFeatures('AdminPositions');
        $manifest = FeatureRegistry::make()->all()['admin_positions'];
        $items = $manifest['slots']['panel_screens'];
        $portalOnly = array_values(array_filter($items, fn ($i) => ($i['portal_only'] ?? false) === true));

        $this->assertCount(25, $portalOnly, 'the region and country portal screens of the positions (the live rooms ones belong to the live feature, the agencies, BD and voice rooms ones to their features)');
        $this->assertSame([], array_values(array_filter($portalOnly, fn ($i) => isset($i['path']))));

        $registered = config('portal_screens.screens');
        foreach ($items as $i) {
            $this->assertArrayHasKey($i['id'], $registered, "{$i['id']} is a registered screen");
        }

        $entry = config('feature_screens.features.admin_positions');
        $this->assertSame(['admin-rewards-histories', 'admin-rewards', 'super-roles', 'update-super-roles', 'super-package-rewards'], $entry['screens'], 'only the five admin screens have a path; no generic portal path closes a base screen');
        $this->assertCount(30, $items, 'the 25 portal screens and the five admin screens (rewards, super roles, super package rewards)');
        $this->assertGreaterThanOrEqual(25, count($entry['portal_controllers']));
        $this->assertNotContains('App\\Admin\\Controllers\\Screens\\PortalUsersController', $entry['portal_controllers']);
        foreach ($entry['portal_controllers'] as $class) {
            $this->assertStringStartsWith('Modules\\AdminPositions\\', ltrim($class, '\\'));
        }
    }
}

final class PortalOnlyProbe
{
    public function index(): string
    {
        return 'ok';
    }
}
