<?php

namespace Modules\Live\Tests\Feature\Regression;

use Tests\Feature\Regression\AgencyUserJobGridRendersWithRowsTest;
use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;

/**
 * admin|region|country /live-rooms: the three copies of LiveStreamController still
 * build their grid after the unreachable room-moderation actions were deleted.
 *
 * What was removed and why it could not be reached
 * ------------------------------------------------
 * Each copy carried updatePinStatus, removeAdmin, addVisitor, kickVisitor,
 * unbanVisitor, getUsers and updateBasicInfo. Route::resource registers seven
 * verbs (index/create/store/show/edit/update/destroy) and nothing else, and all
 * three resources are registered exactly that way:
 *
 *     app/Admin/routes.php:297           Route::resource('live-rooms', 'LiveStreamController');
 *     Modules/AdminPositions/Region/Routes/web.php:192  Route::resource('live-rooms', LiveStreamController::class);
 *     Modules/AdminPositions/Country/Routes/web.php:297 Route::resource('live-rooms', LiveStreamController::class);
 *
 * So the only routes those seven names have ever had belong to RoomController
 * (admin/rooms/{id}/kick-visitor and friends). Modules/VoiceRooms/Resources/views/room_profile.blade.php
 * is one shared file for all six controllers and hardcodes admin_url(...) and
 * route('admin.rooms.basic_update'), so every button on the room profile posts to
 * the admin RoomController regardless of which portal rendered the page. The
 * LiveStreamController copies were never the target of a single request.
 *
 * buildTabsHeader, grid2 and detail went with them: the first two had only
 * commented-out call sites, and MainController::show() returns early when the
 * child overrides show() (actionOverridden), which all three do - so detail()
 * was unreachable too.
 *
 * Why this test seeds a room
 * --------------------------
 * Grid::render() catches \Exception and swaps the grid for
 * admin::partials.exception, so a broken screen still answers 200 (and, with
 * APP_DEBUG off, renders blank). Worse, every per-column display() callback runs
 * once per row: on an empty table none of them run at all and a passing test
 * proves nothing. rooms is empty in meow_qa_test, so the fixture inserts a live
 * room with an owner, and each case asserts the row is on the page.
 */
class LiveStreamPortalGridRendersWithRowsTest extends RegressionTestCase
{
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;
    use \Modules\Live\Tests\Support\SignsIntoThePanel;

    use DetectsAdminExceptionPanel;

    /** The actions deleted from all three copies because no route ever reached them. */
    private const PURGED_ACTIONS = [
        'updatePinStatus', 'removeAdmin', 'addVisitor', 'kickVisitor',
        'unbanVisitor', 'getUsers', 'updateBasicInfo',
        'grid2', 'detail', // buildTabsHeader is back on purpose: the live grids share the rooms grids' tabs (#456 step 4)
    ];

    private const LIVE_ROOM_CONTROLLERS = [
        \Modules\Live\Admin\Controllers\LiveStreamController::class,
        \Modules\Live\Admin\Controllers\Portal\RegionLiveStreamController::class,
        \Modules\Live\Admin\Controllers\Portal\CountryLiveStreamController::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLiveSwitch();

        // the admin grid needs only what a server with Live has; the region and country grids need the portals feature (AdminPositions, closed on
        // appgo-test): they skip when it is not installed, and the admin grid is judged without it
        foreach ($this->gridTables(false) as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /** @return list<string> */
    private function gridTables(bool $portals): array
    {
        $tables = ['f_live__streams', 'live_session_viewers', 'countries', 'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'];

        return $portals ? array_merge($tables, ['regions', 'region_countries']) : $tables;
    }

    private function requirePortals(): void
    {
        if (! \Nwidart\Modules\Facades\Module::has('AdminPositions') || ! \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions')) {
            $this->markTestSkipped('the region and country portals belong to the portals feature (AdminPositions): it is not enabled in this run.');
        }
        foreach ($this->gridTables(true) as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("the region and country portals need the portals feature: table `{$t}` is missing (it is not installed).");
            }
        }
    }

    // ---- the three screens -------------------------------------------------

    public function test_admin_panel_live_rooms_grid_renders_with_a_row(): void
    {
        $countryId = $this->insertCountry();
        $stream = $this->seedStream($countryId, true, 2);

        $this->loginAsPlatformAdmin();

        $response = $this->get('/admin/live-rooms');
        $this->assertGridRendered($response, '/admin/live-rooms', $stream['title'], $stream['owner']);
        $body = (string) $response->getContent();
        $this->assertStringContainsString('/admin/live-rooms/' . $stream['id'], $body, 'the stream of the list links to the live-rooms resource');
        $this->assertStringNotContainsString('/admin/rooms/' . $stream['id'], $body, 'and not to the rooms resource');
    }

    public function test_region_portal_live_rooms_grid_renders_with_a_row(): void
    {
        $this->requirePortals();
        $countryId = $this->insertCountry();
        $stream = $this->seedStream($countryId);

        // Region scope is the RegionAccount's own countries, so the manager must really own the fixture's country; an out-of-scope manager gets an
        // empty list and proves nothing.
        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms'], $countryId);

        $this->assertGridRendered($this->get('/region/live-rooms'), '/region/live-rooms', $stream['title'], $stream['owner']);
    }

    public function test_country_portal_live_rooms_grid_renders_with_a_row(): void
    {
        $this->requirePortals();
        $countryId = $this->insertCountry();
        $stream = $this->seedStream($countryId);

        // The country copy is the only one whose permission_name is 'live-rooms' (the other two say 'rooms'), so these are the slugs a real
        // country manager holds - PermissionTypeSeeder gives the type browse+show only.
        $this->loginAsScopedPortalManager('country', ['browse-live-rooms', 'show-live-rooms'], $countryId);

        $response = $this->get('/country/live-rooms');
        $this->assertGridRendered($response, '/country/live-rooms', $stream['title'], $stream['owner']);
        $this->assertStringContainsString('/country/live-rooms/' . $stream['id'], (string) $response->getContent(), 'a country links to its own live-rooms resource, not the rooms one');
    }

    // ---- the purge stays purged -------------------------------------------

    /**
     * Deleting the methods is only half the guard: re-adding one is harmless
     * until someone also gives it a route, and giving it a route is what turns
     * a cosmetic bug into a real write surface. Assert both.
     */
    public function test_no_live_room_controller_declares_or_routes_the_purged_actions(): void
    {
        $declared = [];

        foreach (self::LIVE_ROOM_CONTROLLERS as $class) {
            foreach (self::PURGED_ACTIONS as $action) {
                if (method_exists($class, $action)
                    && (new \ReflectionMethod($class, $action))->getDeclaringClass()->getName() === $class) {
                    $declared[] = $class . '::' . $action;
                }
            }
        }

        $this->assertSame(
            [],
            $declared,
            "LiveStreamController declares a purged action again:\n  " . implode("\n  ", $declared) . "\n"
            . 'Route::resource registers seven verbs; none of these is one of them, and '
            . 'room_profile.blade.php posts every button to the admin RoomController.'
        );

        $routed = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_contains($action, 'LiveStreamController@')) {
                continue;
            }

            $method = substr($action, strpos($action, '@') + 1);

            if (in_array($method, self::PURGED_ACTIONS, true)) {
                $routed[] = implode('|', $route->methods()) . ' ' . $route->uri() . ' -> ' . $action;
            }
        }

        $this->assertSame(
            [],
            $routed,
            "A purged LiveStreamController action has a route again:\n  " . implode("\n  ", $routed) . "\n"
            . 'Region and country roles only ever hold browse-/show- on rooms and live-rooms '
            . '(PermissionTypeSeeder), so routing a write action here needs an authorization '
            . 'decision first, not a route line.'
        );
    }

    /**
     * The seven resource verbs are the whole surface of each resource. If this
     * set moves, a route was added or lost - which is the one thing the purge
     * must not have done.
     */
    public function test_each_live_rooms_resource_still_exposes_exactly_the_seven_resource_verbs(): void
    {
        $expected = ['create', 'destroy', 'edit', 'index', 'show', 'store', 'update'];

        $resources = [
            'admin/live-rooms'   => \Modules\Live\Admin\Controllers\LiveStreamController::class,
            'region/live-rooms'  => \Modules\Live\Admin\Controllers\Portal\RegionLiveStreamController::class,
            'country/live-rooms' => \Modules\Live\Admin\Controllers\Portal\CountryLiveStreamController::class,
        ];

        $portalsInstalled = \Nwidart\Modules\Facades\Module::has('AdminPositions') && \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions');

        foreach ($resources as $prefix => $class) {
            // the region and country resources mount with the portals feature (AdminPositions): without it only the admin resource exists
            if (! $portalsInstalled && $prefix !== 'admin/live-rooms') {
                continue;
            }

            $actions = [];

            foreach (Route::getRoutes() as $route) {
                // the registry names a feature's controllers absolutely (a leading backslash)
                if (str_starts_with(ltrim($route->getActionName(), '\\'), $class . '@')) {
                    $actions[] = $route->getActionMethod();
                }
            }

            $actions = array_values(array_unique($actions));
            sort($actions);

            // The country portal has no create/store for live rooms (#456 step 4): its grid has no
            // create button and POST /country/live-rooms answered 500.
            $this->assertSame(
                $prefix === 'country/live-rooms' ? ['destroy', 'edit', 'index', 'show', 'update'] : $expected,
                $actions,
                $prefix . ' no longer exposes exactly the resource verbs it is meant to have.'
            );
        }
    }

    // ---- assertions --------------------------------------------------------

    private function assertGridRendered($response, string $path, string $roomName, string $ownerName): void
    {
        $this->assertSame(
            200,
            $response->getStatusCode(),
            $path . ' returned ' . $response->getStatusCode() . '.'
        );

        $this->assertNoAdminExceptionPanel($response, $path);

        $body = (string) $response->getContent();

        $this->assertStringContainsString(
            $roomName,
            $body,
            $path . ' answered 200 but the seeded room is not on the page: the grid did not '
            . 'build, or the query scoped the row out. An empty grid runs no column callback '
            . 'and asserts nothing.'
        );

        $this->assertStringContainsString(
            $ownerName,
            $body,
            $path . ' rendered the room row without its owner card; the owner column callback '
            . 'did not run.'
        );
    }
}
