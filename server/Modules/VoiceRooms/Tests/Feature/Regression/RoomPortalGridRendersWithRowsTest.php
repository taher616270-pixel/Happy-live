<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;

/**
 * admin|region|country /rooms: the three copies of RoomController still build
 * their grid after the unreachable room-moderation actions were deleted from
 * the two portal copies.
 *
 * What was removed from the portal copies, and why nothing could reach it
 * ----------------------------------------------------------------------
 * Route::resource registers seven verbs (index/create/store/show/edit/update/
 * destroy) and nothing else. Both portal resources are registered exactly that
 * way and carry no companion Route::get/post lines:
 *
 *     Modules/AdminPositions/Region/Routes/web.php:211   Route::resource('rooms', RoomController::class);
 *     Modules/AdminPositions/Country/Routes/web.php:312  Route::resource('rooms', RoomController::class);
 *
 * The admin copy is different: app/Admin/routes.php:295-307 registers seven
 * extra routes by hand (remove-admin, add-visitor, kick-visitor, unban-visitor,
 * info, update-pin-status, get-users, microphones), so the admin copy keeps all
 * of those methods and this test asserts they are still routed.
 *
 * Modules/VoiceRooms/Resources/views/room_profile.blade.php is a single shared file behind all six
 * room controllers and hardcodes admin_url(...) / route('admin.rooms.basic_update'),
 * so every button on the room profile posts to the ADMIN RoomController no
 * matter which portal rendered the page. The region and country copies of those
 * methods were never the target of a request - which is also the only reason
 * their missing `actions-switch` permission check was not a live hole.
 *
 * grid2() went with them: its only call site is commented out in both portals
 * (Region:47, Country:48). detail() went too: MainController::show() returns
 * early when the child overrides show() (actionOverridden), and all three
 * copies override it, so detail() is unreachable in all three.
 *
 * Why this test seeds a room, a visitor, a microphone and an admin
 * ---------------------------------------------------------------
 * Grid::render() catches \Exception and swaps the grid for
 * admin::partials.exception, so a broken screen still answers 200 - and with
 * APP_DEBUG off it renders blank, which is what a customer sees. On top of
 * that, every per-column display() callback runs once per row: against an empty
 * `rooms` table not one of them executes and a green test proves nothing.
 * `rooms` is empty in meow_qa_test, so the fixture inserts a full row and each
 * case asserts the row reached the page.
 */
class RoomPortalGridRendersWithRowsTest extends RegressionTestCase
{
    use DetectsAdminExceptionPanel;

    /** Deleted from the region and country copies: no route has ever reached them. */
    private const PURGED_ACTIONS = [
        'updatePinStatus', 'removeAdmin', 'addVisitor', 'kickVisitor',
        'unbanVisitor', 'getUsers', 'updateBasicInfo', 'grid2', 'detail',
        'setupPinModalScript',
    ];

    private const PORTAL_CONTROLLERS = [
        \Modules\VoiceRooms\Admin\Controllers\Screens\Portal\RegionPortalRoomController::class,
        \Modules\VoiceRooms\Admin\Controllers\Screens\Portal\CountryPortalRoomController::class,
    ];

    /**
     * The admin copy keeps every one of these: each has a hand-registered route
     * in app/Admin/routes.php and the shared room_profile blade posts to it.
     */
    private const ADMIN_ROUTED_ACTIONS = [
        'removeAdmin', 'addVisitor', 'kickVisitor', 'unbanVisitor',
        'updateBasicInfo', 'updatePinStatus', 'getUsers',
        'getRoomMicrophones', 'getRoomsMicrophones',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'rooms', 'room_visitors', 'room_microphones', 'countries', 'regions',
            'region_countries', 'admin_users', 'admin_roles', 'admin_role_users',
            'admin_permissions', 'admin_role_permissions',
        ] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        // DetectsAdminExceptionPanel can only see the panel when app.debug is on:
        // the blade is wrapped in @if(... && config('app.debug') == true), so with
        // debug off a failed grid renders as the empty string and the sweep would
        // pass on a dead screen.
        config(['app.debug' => true]);
    }

    // ---- the three screens -------------------------------------------------

    public function test_admin_panel_rooms_grid_renders_with_a_row(): void
    {
        $countryId = $this->insertCountry();
        [$roomName, $ownerName] = $this->seedAudioRoom($countryId);

        $this->loginAsPlatformAdmin();

        $this->assertGridRendered($this->get('/admin/rooms'), '/admin/rooms', $roomName, $ownerName);
    }

    public function test_region_portal_rooms_grid_renders_with_a_row(): void
    {
        $countryId = $this->insertCountry();
        [$roomName, $ownerName] = $this->seedAudioRoom($countryId);

        // Region scope is Common::areaIds() -> the RegionAccount's own
        // countries. The manager must really own the fixture's country, or the
        // grid is scoped empty and every column callback is skipped again.
        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms'], $countryId);

        $this->assertGridRendered($this->get('/region/rooms'), '/region/rooms', $roomName, $ownerName);
    }

    public function test_country_portal_rooms_grid_renders_with_a_row(): void
    {
        $countryId = $this->insertCountry();
        [$roomName, $ownerName] = $this->seedAudioRoom($countryId);

        // The country copy scopes on Admin::user()->country_id, so the manager
        // row must carry the fixture's country_id (loginAsScopedPortalManager
        // sets it).
        $this->loginAsScopedPortalManager('country', ['browse-rooms', 'show-rooms'], $countryId);

        $this->assertGridRendered($this->get('/country/rooms'), '/country/rooms', $roomName, $ownerName);
    }

    // ---- the purge stays purged -------------------------------------------

    /**
     * Deleting the methods is only half the guard. Re-adding one is harmless
     * until somebody also gives it a route, and that is the step that turns a
     * cosmetic leftover into a real write surface - these methods carry no
     * `actions-switch` check in either portal copy, unlike the admin copy.
     * Assert both halves.
     */
    public function test_no_portal_room_controller_declares_or_routes_the_purged_actions(): void
    {
        $declared = [];

        foreach (self::PORTAL_CONTROLLERS as $class) {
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
            "A portal RoomController declares a purged action again:\n  " . implode("\n  ", $declared) . "\n"
            . 'Route::resource registers seven verbs; none of these is one of them, and '
            . 'room_profile.blade.php posts every button to the admin RoomController.'
        );

        $routed = [];

        foreach (Route::getRoutes() as $route) {
            $action = ltrim($route->getActionName(), '\\');

            foreach (self::PORTAL_CONTROLLERS as $class) {
                if (! str_starts_with($action, $class . '@')) {
                    continue;
                }

                if (in_array($route->getActionMethod(), self::PURGED_ACTIONS, true)) {
                    $routed[] = implode('|', $route->methods()) . ' ' . $route->uri() . ' -> ' . $action;
                }
            }
        }

        $this->assertSame(
            [],
            $routed,
            "A purged portal action has a route again:\n  " . implode("\n  ", $routed) . "\n"
            . 'These methods never carried the `actions-switch` permission check the admin '
            . 'copy has, so routing one needs an authorization decision first, not a route line.'
        );
    }

    /**
     * The seven resource verbs are the whole surface of each portal resource.
     * If this set moves, a route was added or lost - the one thing the purge
     * must not have done.
     */
    public function test_each_portal_rooms_resource_still_exposes_exactly_the_seven_resource_verbs(): void
    {
        $expected = ['create', 'destroy', 'edit', 'index', 'show', 'store', 'update'];

        foreach ([
            'region/rooms'  => \Modules\VoiceRooms\Admin\Controllers\Screens\Portal\RegionPortalRoomController::class,
            'country/rooms' => \Modules\VoiceRooms\Admin\Controllers\Screens\Portal\CountryPortalRoomController::class,
        ] as $prefix => $class) {
            $actions = [];

            foreach (Route::getRoutes() as $route) {
                if (str_starts_with(ltrim($route->getActionName(), '\\'), $class . '@')) {
                    $actions[] = $route->getActionMethod();
                }
            }

            $actions = array_values(array_unique($actions));
            sort($actions);

            // A country does not create rooms from its panel (the grid has no create button; the
            // app's owners do), and POST /country/rooms used to answer 500: #456 step 4 took
            // create and store off its routes.
            $this->assertSame(
                str_starts_with($prefix, 'country/') ? ['destroy', 'edit', 'index', 'show', 'update'] : $expected,
                $actions,
                $prefix . ' no longer exposes exactly the resource verbs it is meant to have.'
            );
        }
    }

    /**
     * The admin copy is NOT part of the purge: every one of these has a
     * hand-registered route in app/Admin/routes.php and the shared room profile
     * blade posts to it from all six portals. Losing one breaks the room
     * profile page for every portal at once, silently - the buttons just stop
     * answering.
     */
    public function test_admin_room_controller_keeps_every_action_that_still_has_a_route(): void
    {
        $class = \Modules\VoiceRooms\Admin\Controllers\RoomController::class;

        $routedMethods = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with(ltrim($route->getActionName(), '\\'), $class . '@')) {
                $routedMethods[] = $route->getActionMethod();
            }
        }

        $routedMethods = array_unique($routedMethods);

        foreach (self::ADMIN_ROUTED_ACTIONS as $action) {
            $this->assertContains(
                $action,
                $routedMethods,
                'admin RoomController::' . $action . ' lost its route; the shared '
                . 'room_profile.blade.php posts here from every portal.'
            );

            $this->assertTrue(
                method_exists($class, $action),
                'admin RoomController::' . $action . ' was deleted while its route still exists.'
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

    // ---- fixtures ----------------------------------------------------------

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'QA-RM-' . uniqid(),
            'e_name'     => 'QA-RM-EN-' . uniqid(),
            'status'     => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * One audio room (scopeAudio filters on rooms.type = 'audio') owned by an
     * account in $countryId, with a visitor for withCount('roomVisitors'), a
     * seated microphone so the microphone column callback has something to
     * render, and a room admin so the max_admin column is not the empty case.
     *
     * @return array{0:string,1:string} room name and owner name - both on the page
     */
    private function seedAudioRoom(int $countryId): array
    {
        $suffix    = uniqid();
        $ownerName = 'QARMOWNER' . $suffix;
        $micName   = 'QARMMIC' . $suffix;

        $owner   = $this->makeUser(['name' => $ownerName]);
        $visitor = $this->makeUser();
        $micUser = $this->makeUser(['name' => $micName]);

        // users.uid is UNIQUE; derive it from the row key so repeat runs cannot
        // collide on 1062. country_id goes through the query builder because
        // both portal grids scope on it and it is not in the model's fillable.
        foreach ([$owner, $visitor, $micUser] as $u) {
            DB::table('users')->where('id', $u->id)->update([
                'uid'       => 910000000 + $u->id,
                'country_id' => $countryId,
            ]);
        }

        $roomName = 'QAAUDIOROOM' . $suffix;

        $roomId = (int) DB::table('rooms')->insertGetId([
            'numid'       => '8' . $owner->id . random_int(1000, 9999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => $roomName,
            'room_admin'  => (string) $micUser->id,
            'type'        => 'audio',
            'is_live'     => 0,
            'pin'         => 1,
            'is_top'      => 1,
            'top_room'    => 1,
            'max_admin'   => 5,
            'microphone'  => (string) $micUser->id,
            'session'     => 0,
            'hour_hot'    => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('room_visitors')->insert([
            'room_id'    => $roomId,
            'user_id'    => $visitor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('room_microphones')->insert([
            'room_id'    => $roomId,
            'user_id'    => $micUser->id,
            'position'   => 0,
            'status'     => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$roomName, $ownerName];
    }

    /**
     * Same shape as LiveStreamPortalGridRendersWithRowsTest::loginAsPlatformAdmin(),
     * including the http_path='*' permission row.
     *
     * That row is not decoration. The /admin group carries laravel-admin's route
     * permission middleware, and its denial path is
     * Encore\Admin\Auth\Permission::error() -> Pjax::respond(), which ends in
     * `exit;` (vendor/encore/laravel-admin/src/Middleware/Pjax.php:54-56): the
     * process is killed mid-test, PHPUnit prints no verdict, and the exit status
     * is 0 - which reads as a pass. The region and country groups list their
     * middleware explicitly and do not include it, so only this fixture needs it.
     */
    private function loginAsPlatformAdmin(): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-rm-admin-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-RM-ADMIN',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => '*-' . $suffix,
            'http_method' => '',
            'http_path'   => '*',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /**
     * A portal manager holding exactly the slugs its type gets from
     * PermissionTypeSeeder - not the administrator role, which short-circuits
     * both Permission::check and AdminRbacGuard, and would also send
     * Common::resolveRegionAccount() to session('area_manager_id') and hand the
     * region grid an empty country scope.
     *
     * The role slug is unique per call so the shared seeded roles keep their
     * real permission sets.
     */
    private function loginAsScopedPortalManager(string $type, array $permissionSlugs, int $countryId): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-rm-' . $type . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-RM-' . strtoupper($type),
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-rm-' . $type . '-' . $suffix, ['name' => 'QA RM ' . $type]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $this->permissionId($slug),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        if ($type === 'region') {
            $regionId = DB::table('regions')->insertGetId([
                'name'       => 'QA-RM-REGION-' . $suffix,
                'manager_id' => $adminId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('region_countries')->insert([
                'region_id'  => $regionId,
                'country_id' => $countryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** admin_permissions.slug is UNIQUE and the seeder ships these; reuse, insert only if absent. */
    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
