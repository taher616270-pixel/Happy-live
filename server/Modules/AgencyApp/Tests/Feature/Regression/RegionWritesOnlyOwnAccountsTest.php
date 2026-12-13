<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-09-29 (#344): a region manager may write only its OWN
 * accounts - country accounts under it (country-users), its own staff
 * (auth-users), roles, and official messages. Everything else in the region
 * portal becomes view-only: agencies (including reassigning an agency's BD),
 * shipping agencies, agency hosts, app users, rooms, live rooms and the
 * reward center.
 *
 * Same approach as #335: the write-capable trait each of these screens
 * shares with the country portal gains a portalIsReadOnly()-shaped hook
 * (false by default), Region's own controller overrides it to true, and
 * Country is untouched. Two row actions posting through _handle_action_
 * (ChangeUsersAgencyAction, CountryDedicateRewardAction) are removed from
 * Region\Http\Controllers\HandleController::allowedActions() entirely.
 */
class RegionWritesOnlyOwnAccountsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'admin_users', 'countries', 'regions', 'region_countries', 'users',
            'agencies', 'rooms',
            'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions',
        ] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    // ======================================================== agencies

    public function test_region_cannot_write_an_agency_country_still_can(): void
    {
        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgencyRow($countryId, 1);
        $originalName = DB::table('agencies')->where('id', $agencyId)->value('name');

        $this->loginAsRegionManager($countryId, ['create-agency', 'edit-agency']);

        $storeResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/region/agencies', [
            'name' => 'qa-344-blocked-' . uniqid(),
        ]);
        $this->assertSame(403, $storeResponse->getStatusCode(),
            'Region created an agency. HTTP ' . $storeResponse->getStatusCode());

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/agencies/{$agencyId}", [
            'name' => 'qa-344-renamed-' . uniqid(),
        ]);
        $this->assertSame(403, $putResponse->getStatusCode(),
            'Region updated an agency. HTTP ' . $putResponse->getStatusCode());
        $this->assertSame($originalName, DB::table('agencies')->where('id', $agencyId)->value('name'));

        $this->loginAsCountryManager($countryId, ['edit-agency']);

        $countryPut = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/country/agencies/{$agencyId}", [
            'name' => $originalName,
            'phone' => '10000000',
        ]);
        $this->assertNotSame(403, $countryPut->getStatusCode(),
            'Country can no longer reach agency update at all. HTTP ' . $countryPut->getStatusCode());
    }

    public function test_region_handle_action_change_users_agency_is_refused(): void
    {
        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgencyRow($countryId, 1);

        $this->loginAsRegionManager($countryId, ['change-users-agency-switch-agency']);

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/region/_handle_action_', [
            '_action' => str_replace('\\', '_', \Modules\AgencyApp\Actions\ChangeUsersAgencyAction::class),
            '_model' => str_replace('\\', '_', \Modules\AgencyApp\Entities\Agency::class),
            '_key' => $agencyId,
        ]);

        $this->assertSame(403, $response->getStatusCode(),
            'Region changed a host\'s agency through _handle_action_. HTTP ' . $response->getStatusCode());
    }

    // ================================================= shipping agencies

    public function test_region_cannot_write_a_shipping_agency(): void
    {
        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgencyRow($countryId, 2);
        $originalName = DB::table('agencies')->where('id', $agencyId)->value('name');

        $this->loginAsRegionManager($countryId, ['create-shipping-agency', 'edit-shipping-agency']);

        $storeResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/region/charge-agencies', [
            'name' => 'qa-344-blocked-' . uniqid(),
        ]);
        // a charge agency is the platform admin's alone (agencies 1.7.5): the portals' write routes are not registered (405), and the
        // controller refuses its own write too (403) - both are pinned, the route table and the controller
        $this->assertContains($storeResponse->getStatusCode(), [403, 405],
            'Region created a shipping agency. HTTP ' . $storeResponse->getStatusCode());
        $this->assertSame(403, $this->controllerStatus(fn ($c) => $c->store()), 'the controller itself writes a charge agency');

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/charge-agencies/{$agencyId}", [
            'name' => 'qa-344-renamed-' . uniqid(),
        ]);
        $this->assertContains($putResponse->getStatusCode(), [403, 405],
            'Region updated a shipping agency. HTTP ' . $putResponse->getStatusCode());
        $this->assertSame(403, $this->controllerStatus(fn ($c) => $c->update($agencyId)), 'the controller itself updates a charge agency');
        $this->assertSame($originalName, DB::table('agencies')->where('id', $agencyId)->value('name'));
    }

    public function test_region_cannot_toggle_shipping_agency_inline_switch(): void
    {
        $countryId = $this->insertCountry();
        $agencyId = $this->insertAgencyRow($countryId, 2);

        $this->loginAsRegionManager($countryId, ['edit-shipping-agency', 'switches-switch-shipping-agency']);

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/charge-agencies/{$agencyId}", [
            'is_frozen' => 1,
            '_edit_inline' => true,
        ]);

        $this->assertContains($response->getStatusCode(), [403, 405],
            'Region froze a shipping agency through the inline switch. HTTP ' . $response->getStatusCode());
        request()->merge(['is_frozen' => 1, '_edit_inline' => true]);
        $this->assertSame(403, $this->controllerStatus(fn ($c) => $c->update($agencyId)), 'the controller itself froze a charge agency');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));
    }

    /** the HTTP status the region's charge agency controller answers a call made straight to it (no route needed) */
    private function controllerStatus(callable $call): int
    {
        try {
            $call(app(\Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $e->getStatusCode();
        }

        return 200;
    }

    // ============================================================ hosts

    public function test_region_cannot_write_an_agency_host(): void
    {
        $countryId = $this->insertCountry();
        $hostId = $this->insertHost($countryId);
        $originalName = DB::table('users')->where('id', $hostId)->value('name');

        $this->loginAsRegionManager($countryId, ['edit-host']);

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/ag/users/{$hostId}", [
            'name' => 'qa-344-renamed-' . uniqid(),
        ]);
        $this->assertSame(403, $putResponse->getStatusCode(),
            'Region updated an agency host. HTTP ' . $putResponse->getStatusCode());
        $this->assertSame($originalName, DB::table('users')->where('id', $hostId)->value('name'));
    }

    // ============================================================ users

    public function test_region_cannot_write_an_app_user(): void
    {
        $countryId = $this->insertCountry();
        $user = $this->makeUser(['country_id' => $countryId]);
        $originalName = $user->name;

        $this->loginAsRegionManager($countryId, ['edit-users']);

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/users/{$user->id}", [
            'name' => 'qa-344-renamed-' . uniqid(),
            'password' => 'AttackerChosenPassword123!',
        ]);
        $this->assertSame(403, $putResponse->getStatusCode(),
            'Region updated an app user. HTTP ' . $putResponse->getStatusCode());

        $user->refresh();
        $this->assertSame($originalName, $user->name);
    }

    // ============================================================= rooms

    public function test_region_cannot_write_a_room(): void
    {
        $countryId = $this->insertCountry();
        $roomId = $this->insertRoom($countryId);
        $originalName = DB::table('rooms')->where('id', $roomId)->value('room_name');

        $this->loginAsRegionManager($countryId, ['create-rooms', 'edit-rooms', 'delete-rooms']);

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/rooms/{$roomId}", [
            'room_name' => 'qa-344-renamed-' . uniqid(),
        ]);
        $this->assertSame(403, $putResponse->getStatusCode(),
            'Region updated a room. HTTP ' . $putResponse->getStatusCode());
        $this->assertSame($originalName, DB::table('rooms')->where('id', $roomId)->value('room_name'));

        $deleteResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/region/rooms/{$roomId}");
        $this->assertSame(403, $deleteResponse->getStatusCode(),
            'Region deleted a room. HTTP ' . $deleteResponse->getStatusCode());
        $this->assertTrue(DB::table('rooms')->where('id', $roomId)->exists());
    }

    // ======================================================== live rooms

    public function test_region_cannot_write_a_live_room(): void
    {
        $countryId = $this->insertCountry();
        $roomId = $this->insertRoom($countryId);
        $originalName = DB::table('rooms')->where('id', $roomId)->value('room_name');

        $this->loginAsRegionManager($countryId, ['create-rooms', 'edit-rooms', 'delete-rooms']);

        $putResponse = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->put("/region/live-rooms/{$roomId}", [
            'room_name' => 'qa-344-renamed-' . uniqid(),
        ]);
        $this->assertSame(403, $putResponse->getStatusCode(),
            'Region updated a live room. HTTP ' . $putResponse->getStatusCode());
        $this->assertSame($originalName, DB::table('rooms')->where('id', $roomId)->value('room_name'));
    }

    // ========================================================== rewards

    /**
     * Owner hotfix 2026-10-11 (RegionDedicatesToItsCountriesTest): a region hands its reward pool on to the country managers of its own
     * area through _handle_action_, so the action is reachable WITH the dedicate-switch permission - and only with it.
     */
    public function test_region_handle_action_dedicate_reward_is_refused_without_the_permission(): void
    {
        $countryId = $this->insertCountry();
        $managerId = $this->loginAsRegionManager($countryId, ['browse-reward-center']);
        $poolId = $this->insertRewardPool($managerId);

        $response = $this->dedicate($poolId);

        $this->assertSame(403, $response->getStatusCode(),
            'Region without the dedicate permission dedicated a reward through _handle_action_. HTTP ' . $response->getStatusCode());
        $this->assertPoolUntouched($poolId);
    }

    /** the permission opens the door, not the coin: a coin pool is refused by the action itself and nothing moves */
    public function test_region_with_the_permission_still_cannot_dedicate_a_coin_pool(): void
    {
        $countryId = $this->insertCountry();
        $managerId = $this->loginAsRegionManager($countryId, ['dedicate-switch-reward-center']);
        $poolId = $this->insertRewardPool($managerId);

        $response = $this->dedicate($poolId);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('error', $response->json('toastr.type'), 'the action answers with an error toast');
        $this->assertSame('Country and region rewards are VIP or store products only', $response->json('toastr.content'));
        $this->assertPoolUntouched($poolId);
    }

    private function insertRewardPool(int $managerId): int
    {
        // a manager's pool as every writer stores it (#633: is_pool = 1 is a budget held by a manager account; the column's default 0 is a
        // grant to a player) - DedicateAdminPackageReward, RewardPoolDistribution and CountryReward's creating hook all write 1 here
        return (int) DB::table('admin_rewards')->insertGetId([
            'super_admin_id' => $managerId, 'type' => 'coin', 'target' => 500, 'is_pool' => 1,
            'no_reward' => 5, 'gave_reward_no' => 0, 'user_type' => 'region',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dedicate(int $poolId): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/region/_handle_action_', [
            '_action' => str_replace(chr(92), '_', \Modules\AdminPositions\Region\Actions\CountryDedicateRewardAction::class),
            'id' => $poolId,
        ]);
    }

    private function assertPoolUntouched(int $poolId): void
    {
        $this->assertSame(0, (int) DB::table('admin_rewards')->where('id', $poolId)->value('gave_reward_no'), 'nothing was given out of the pool');
        $this->assertSame(1, DB::table('admin_rewards')->where('super_admin_id', DB::table('admin_rewards')->where('id', $poolId)->value('super_admin_id'))->count(), 'no reward row was written');
    }

    // ============================================================ fixtures

    private function insertCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-344-' . uniqid(),
            'e_name' => 'QA-344-EN-' . uniqid(),
            'status' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertAgencyRow(int $countryId, int $type): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-344-AG-' . uniqid(),
            'app_owner_id' => null,
            'type' => $type,
            'country_id' => $countryId,
            'is_frozen' => 0,
            'coins' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertHost(int $countryId): int
    {
        $agencyId = $this->insertAgencyRow($countryId, 1);
        $host = $this->makeUser(['country_id' => $countryId, 'is_host' => 1]);
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $agencyId]);

        return $host->id;
    }

    private function insertRoom(int $countryId): int
    {
        $owner = $this->makeUser(['country_id' => $countryId]);

        return (int) DB::table('rooms')->insertGetId([
            'numid' => '9' . $owner->id . random_int(1000, 9999),
            'uid' => $owner->id,
            'room_status' => '1',
            'room_name' => 'QA-344-ROOM-' . uniqid(),
            'type' => 'live',
            'is_live' => 1,
            'max_admin' => 5,
            'session' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function loginAsRegionManager(int $countryId, array $permissions): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-344-region-' . $suffix,
            'password' => bcrypt('x'),
            'name' => 'QA-344-REGION',
            'type' => 'region',
            'country_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-344-REGION-' . $suffix,
            'manager_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('region_countries')->insert([
            'region_id' => $regionId,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->grantPermissions($adminId, 'region', $permissions);
        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }

    private function loginAsCountryManager(int $countryId, array $permissions): int
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-344-country-mgr-' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'QA-344-COUNTRY',
            'type' => 'country',
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->grantPermissions($adminId, 'country', $permissions);
        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }

    private function grantPermissions(int $adminId, string $roleType, array $permissionSlugs): void
    {
        $suffix = uniqid();
        $roleId = $this->adminRoleId('qa-344-' . $roleType . '-' . $suffix, ['name' => 'QA 344 ' . $roleType]);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId,
            'user_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $this->permissionId($slug),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name' => $slug,
            'slug' => $slug,
            'http_method' => '',
            'http_path' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
