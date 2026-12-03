<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RoomController::edit()/update()/destroy() had no tenant-scope check on
 * either portal - the same class of bug LiveRoomCrossTenantIsolationTest
 * covers for LiveStreamController, confirmed independently here by real HTTP
 * requests against a live app instance (not a source-code read):
 *
 *  - edit() called parent::edit($id, ...->body($this->form()->edit($id))))
 *    with no authorize call and no scope predicate - $this->form()->edit($id)
 *    resolved the Room by raw id, returning HTTP 200 with the target room's
 *    fields (name, cover, admin count, pass, intro, ...) for a region/country
 *    manager scoped to a different country.
 *  - update()/destroy() were not declared in RoomsPortalTrait at all - the
 *    trait pulls in Encore\Admin\Controllers\HasResourceActions via
 *    `use HasResourceActions;`, and PHP resolves a name collision between an
 *    inherited (parent-class) method and one a trait supplies in the trait's
 *    favor. So HasResourceActions::update()/destroy() - a bare
 *    `$this->form()->update($id)` / `$this->form()->destroy($id)`, no scope
 *    predicate - is what actually ran for every Region/Country RoomController
 *    request, confirmed by ReflectionMethod::getFileName() pointing at
 *    vendor/encore/laravel-admin, not this trait, before the fix below.
 *    Verified live: a scoped manager's PUT actually changed another tenancy's
 *    room_name in the database (not just a 200 status), and DELETE actually
 *    removed the row.
 *
 * The permission_name check itself (Permission::check('edit-' . ..)  /
 * ('delete-' . ..)) is enforced separately and correctly by the
 * EnforceResourcePermission controller-middleware (app/Http/Middleware/
 * EnforceResourcePermission.php), which exists specifically because this same
 * trait-collision pattern silently drops MainController::update()/destroy()'s
 * inline Permission::check() call - confirmed live too: a manager holding
 * zero 'rooms' permission rows gets HTTP 403 on the same PUT. So this class
 * is a pure tenant-scope gap, not a permission bypass: a manager who
 * legitimately holds edit-rooms/delete-rooms for their own portal could also
 * read, overwrite or permanently delete any other tenancy's room by id.
 *
 * Fixed by adding RoomsPortalTrait::authorizeRoomForPortal() (same shape as
 * LiveStreamsPortalTrait's) and routing edit()/update()/destroy() through it.
 */
class RoomCrossTenantIsolationTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'rooms', 'countries', 'regions', 'region_countries',
            'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions',
            'admin_role_permissions',
        ] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /**
     * #344 (owner decision 2026-09-29): region rooms are view-only. edit()
     * calls denyRoomsPortalWriteWhenReadOnly() (403) before
     * authorizeRoomForPortal() (404) ever runs, so a foreign-tenancy id gets
     * a blanket 403, not the tenant-scope 404. That is not an information
     * leak - the 403 fires before any room lookup, so the SAME response
     * comes back for an id that does not exist at all (asserted below), and
     * for the manager's OWN room too (see
     * test_region_portal_rooms_are_read_only_even_for_its_own_country). No
     * id, in scope or not, real or not, discloses anything different.
     */
    public function test_region_portal_cannot_open_edit_form_of_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms', 'edit-rooms'], $ownCountryId);

        $foreignResponse = $this->get('/region/rooms/' . $foreignRoomId . '/edit');

        $this->assertSame(
            403,
            $foreignResponse->getStatusCode(),
            'Region manager did not get the read-only refusal on another tenancy\'s room. HTTP '
            . $foreignResponse->getStatusCode()
        );

        $missingResponse = $this->get('/region/rooms/999999999/edit');

        $this->assertSame(
            403,
            $missingResponse->getStatusCode(),
            'Region manager got a different response for a non-existent room id than for a real foreign one - '
            . 'that difference would disclose which ids exist. HTTP ' . $missingResponse->getStatusCode()
        );
    }

    public function test_country_portal_cannot_open_edit_form_of_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);

        $this->loginAsScopedPortalManager('country', ['browse-rooms', 'show-rooms', 'edit-rooms'], $ownCountryId);

        $response = $this->get('/country/rooms/' . $foreignRoomId . '/edit');

        $this->assertSame(
            404,
            $response->getStatusCode(),
            'Country manager opened edit form of a room belonging to another country. HTTP ' . $response->getStatusCode()
        );
    }

    public function test_region_portal_cannot_update_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);
        $originalName     = DB::table('rooms')->where('id', $foreignRoomId)->value('room_name');

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms', 'edit-rooms'], $ownCountryId);

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->put('/region/rooms/' . $foreignRoomId, [
                'room_name' => 'QA-RCX-HACKED-' . uniqid(),
                'room_description' => 'pwned',
            ]);

        $persistedName = DB::table('rooms')->where('id', $foreignRoomId)->value('room_name');

        $this->assertSame(
            $originalName,
            $persistedName,
            'Region manager updated a room belonging to another country. HTTP ' . $response->getStatusCode()
            . ' name went from ' . var_export($originalName, true) . ' to ' . var_export($persistedName, true)
        );
    }

    public function test_country_portal_cannot_update_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);
        $originalName     = DB::table('rooms')->where('id', $foreignRoomId)->value('room_name');

        $this->loginAsScopedPortalManager('country', ['browse-rooms', 'show-rooms', 'edit-rooms'], $ownCountryId);

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->put('/country/rooms/' . $foreignRoomId, [
                'room_name' => 'QA-RCX-HACKED-' . uniqid(),
                'room_description' => 'pwned',
            ]);

        $persistedName = DB::table('rooms')->where('id', $foreignRoomId)->value('room_name');

        $this->assertSame(
            $originalName,
            $persistedName,
            'Country manager updated a room belonging to another country. HTTP ' . $response->getStatusCode()
            . ' name went from ' . var_export($originalName, true) . ' to ' . var_export($persistedName, true)
        );
    }

    public function test_region_portal_cannot_destroy_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms', 'delete-rooms'], $ownCountryId);

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->delete('/region/rooms/' . $foreignRoomId);

        $stillExists = DB::table('rooms')->where('id', $foreignRoomId)->exists();

        $this->assertTrue(
            $stillExists,
            'Region manager DELETED a room belonging to another country. HTTP ' . $response->getStatusCode()
        );
    }

    public function test_country_portal_cannot_destroy_another_tenancys_room(): void
    {
        $ownCountryId     = $this->insertCountry();
        $foreignCountryId = $this->insertCountry();
        $foreignRoomId    = $this->insertRoom($foreignCountryId);

        $this->loginAsScopedPortalManager('country', ['browse-rooms', 'show-rooms', 'delete-rooms'], $ownCountryId);

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->delete('/country/rooms/' . $foreignRoomId);

        $stillExists = DB::table('rooms')->where('id', $foreignRoomId)->exists();

        $this->assertTrue(
            $stillExists,
            'Country manager DELETED a room belonging to another country. HTTP ' . $response->getStatusCode()
        );
    }

    /**
     * #344 (owner decision 2026-09-29): a region manager only writes its own
     * accounts now - rooms are view-only for region, full stop, including
     * rooms inside the manager's own country. This replaces the pre-#344
     * expectation (that a region manager could still edit its own rooms),
     * which the read-only decision made obsolete.
     */
    public function test_region_portal_rooms_are_read_only_even_for_its_own_country(): void
    {
        $countryId    = $this->insertCountry();
        $roomId       = $this->insertRoom($countryId);
        $originalName = DB::table('rooms')->where('id', $roomId)->value('room_name');

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms', 'edit-rooms'], $countryId);

        $this->assertSame(
            403,
            $this->get('/region/rooms/' . $roomId . '/edit')->getStatusCode(),
            'A region manager opened the edit form of a room inside their own country - #344 made rooms view-only for region.'
        );

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->put('/region/rooms/' . $roomId, ['room_name' => 'QA-RCX-SHOULDNOTPERSIST-' . uniqid()]);

        $persistedName = DB::table('rooms')->where('id', $roomId)->value('room_name');

        $this->assertSame(
            $originalName,
            $persistedName,
            'A region manager updated a room inside their own country - #344 made rooms view-only for region. HTTP '
            . $response->getStatusCode()
        );
    }

    public function test_country_portal_can_still_edit_and_update_its_own_room(): void
    {
        $countryId = $this->insertCountry();
        $roomId    = $this->insertRoom($countryId);

        $this->loginAsScopedPortalManager('country', ['browse-rooms', 'show-rooms', 'edit-rooms'], $countryId);

        $this->assertSame(
            200,
            $this->get('/country/rooms/' . $roomId . '/edit')->getStatusCode(),
            'The fix over-scoped: a country manager can no longer open the edit form of a room inside their own country.'
        );

        $response = $this->withoutMiddleware(VerifyCsrfToken::class)
            ->put('/country/rooms/' . $roomId, ['room_name' => 'QA-RCX-OWNOK-' . uniqid()]);

        $persistedName = (string) DB::table('rooms')->where('id', $roomId)->value('room_name');

        $this->assertStringContainsString(
            'QA-RCX-OWNOK-',
            $persistedName,
            'The fix over-scoped: a country manager can no longer update a room inside their own country. HTTP '
            . $response->getStatusCode()
        );
    }

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'QA-RCX-' . uniqid(),
            'e_name'     => 'QA-RCX-EN-' . uniqid(),
            'status'     => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertRoom(int $countryId): int
    {
        $owner = $this->makeUser();

        DB::table('users')->where('id', $owner->id)->update([
            'uid'       => 920000000 + $owner->id,
            'country_id' => $countryId,
        ]);

        return (int) DB::table('rooms')->insertGetId([
            'numid'       => '8' . $owner->id . random_int(1000, 9999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => 'QA-RCX-ROOM-' . uniqid(),
            'type'        => 'audio',
            'max_admin'   => 5,
            'session'     => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    private function loginAsScopedPortalManager(string $type, array $permissionSlugs, int $countryId): void
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-rcx-' . $type . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-RCX-' . strtoupper($type),
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-rcx-' . $type . '-' . $suffix, ['name' => 'QA RCX ' . $type]);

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
                'name'       => 'QA-RCX-REGION-' . $suffix,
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
