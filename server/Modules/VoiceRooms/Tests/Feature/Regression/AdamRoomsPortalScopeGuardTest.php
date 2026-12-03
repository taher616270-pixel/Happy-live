<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 110277e (main): LiveStreamController show()/edit() and RoomController edit()
 * had zero tenant-scope check on either portal - a raw Room::findOrFail($id)
 * or Form::edit($id)/update($id) with no whereHas(owner, ...) predicate,
 * unlike RoomController::show() (Region+Country), which already carried one.
 * update()/destroy() were not written in any of the four controllers at all,
 * so both resolved to the vendor HasResourceActions::update()/destroy() -
 * a trait outranks the parent class it is used in - which have no scope
 * check whatsoever. A region or country manager who knew or guessed a room
 * id belonging to another tenancy could open its edit form, submit an
 * update, or delete it outright, all outside their own scope.
 *
 * This is a direct, trait-free patch (owner directive 2026-09-02: no shared
 * trait on a frozen branch) - each controller gets its own
 * authorizeRoomForPortal($id), reusing the exact predicate its own grid
 * already applies (Region: Common::areaIds(); Country:
 * auth()->user()->country_id), called explicitly before parent::update()/
 * parent::destroy() so the trait can no longer shadow it silently.
 */
class AdamRoomsPortalScopeGuardTest extends RegressionTestCase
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
     * Owner decision #344 (2026-09-29): plain rooms became view-only for
     * region entirely too (RoomController), a foreign room and an in-scope one both refuse with 403 now.
     */
    public function test_region_room_edit_cannot_reach_a_foreign_room(): void
    {
        $ownCountryId = $this->insertCountry();
        $foreignRoomId = $this->insertRoom($this->insertCountry());

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'edit-rooms'], $ownCountryId);

        $this->assertSame(403, $this->get('/region/rooms/' . $foreignRoomId . '/edit')->getStatusCode());
    }

    public function test_region_room_destroy_cannot_delete_a_foreign_room(): void
    {
        $ownCountryId = $this->insertCountry();
        $foreignRoomId = $this->insertRoom($this->insertCountry());

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'delete-rooms'], $ownCountryId);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/region/rooms/' . $foreignRoomId);

        $this->assertTrue(DB::table('rooms')->where('id', $foreignRoomId)->exists());
    }

    public function test_country_room_edit_cannot_reach_a_foreign_room(): void
    {
        $ownCountryId = $this->insertCountry();
        $foreignRoomId = $this->insertRoom($this->insertCountry());

        $this->loginAsScopedPortalManager('country', ['browse-live-rooms', 'edit-live-rooms'], $ownCountryId);

        $this->assertSame(404, $this->get('/country/rooms/' . $foreignRoomId . '/edit')->getStatusCode());
    }

    public function test_country_room_destroy_cannot_delete_a_foreign_room(): void
    {
        $ownCountryId = $this->insertCountry();
        $foreignRoomId = $this->insertRoom($this->insertCountry());

        $this->loginAsScopedPortalManager('country', ['browse-live-rooms', 'delete-live-rooms'], $ownCountryId);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->delete('/country/rooms/' . $foreignRoomId);

        $this->assertTrue(DB::table('rooms')->where('id', $foreignRoomId)->exists());
    }

    /** Owner decision #344 (2026-09-29): view-only even for an in-scope room now. */
    public function test_region_room_still_works_for_own_tenancy(): void
    {
        $countryId = $this->insertCountry();
        $roomId = $this->insertRoom($countryId);

        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'edit-rooms'], $countryId);

        $this->assertSame(403, $this->get('/region/rooms/' . $roomId . '/edit')->getStatusCode(),
            'the room edit screen is view-only for region now (#344)');
    }

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name'       => 'QA-RPS-' . uniqid(),
            'e_name'     => 'QA-RPS-EN-' . uniqid(),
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
            'numid'       => '9' . $owner->id . random_int(1000, 9999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => 'QA-RPS-ROOM-' . uniqid(),
            'type'        => 'audio',
            'is_live'     => 1,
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
            'email'   => 'qa-rps-' . $type . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-RPS-' . strtoupper($type),
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-rps-' . $type . '-' . $suffix, ['name' => 'QA RPS ' . $type]);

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
                'name'       => 'QA-RPS-REGION-' . $suffix,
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
