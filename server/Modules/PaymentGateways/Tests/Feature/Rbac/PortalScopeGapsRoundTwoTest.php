<?php

namespace Modules\PaymentGateways\Tests\Feature\Rbac;

use App\Models\Admin;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Round two of the 2026-09-15 portal-scope sweep: a write path that derives a
 * tenancy column from a raw request id without asking whether that id is inside
 * the scope of the actor.
 *
 *  1. Modules/AdminPositions/Region/Http/Controllers/AppearChargerAgencyController
 *     assignShippingAgencyCountryOnSave() resolves the posted app_owner_id with
 *     an unscoped User::find() and copies the country of that user onto the
 *     agency. country_id IS the tenancy key (constrainShippingAgenciesToPortal),
 *     so an owner id from outside the region seeds the agency into another one.
 *
 * Every case drives a real HTTP request from an admin who holds the write
 * permission for the screen by design, and asserts on the stored row. The
 * "still works" cases are the reverse-risk half: a fix that closes a hole by
 * refusing legitimate work is the worse outcome of the two.
 */
class PortalScopeGapsRoundTwoTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $regionCountryA;

    private int $regionCountryB;

    private int $outsideCountry;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs a real MySQL connection, but the test DB is not MySQL.');
        }

        foreach ([
            'admin_users', 'admin_roles', 'admin_permissions', 'admin_role_permissions',
            'admin_role_users', 'countries', 'regions', 'region_countries', 'agencies',
            'users', 'user_achievement_levels',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table {$table} is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        $this->regionCountryA = $this->makeCountry('RA');
        $this->regionCountryB = $this->makeCountry('RB');
        $this->outsideCountry = $this->makeCountry('OUT');
    }

    // ------------------------------------------------------------------
    // fixtures
    // ------------------------------------------------------------------

    private function makeCountry(string $tag): int
    {
        $suffix = substr(uniqid(), -6);

        return (int) DB::table('countries')->insertGetId([
            'name'       => 'QA ' . $tag . ' ' . $suffix,
            'e_name'     => 'QA ' . $tag . ' ' . $suffix,
            'status'     => '1',
            'iso'        => substr('Q' . $suffix, 0, 8),
            'iso3'       => substr('Q3' . $suffix, 0, 8),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * An admin_users row of the given type, carrying exactly $slugs.
     *
     * Permissions are get-or-create: admin_permissions.slug is UNIQUE and the
     * real slugs ship via seeders, so a raw insert dies with 1062 on every
     * database that has been seeded.
     */
    private function portalAdmin(string $type, ?int $countryId, array $slugs): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-scope2-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA Scope2 ' . $suffix,
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-scope2-' . $suffix, ['type' => $type]);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('admin_permissions')->insertGetId([
                    'name'        => 'QA ' . $slug . ' ' . $suffix,
                    'slug'        => $slug,
                    'http_method' => '', 'http_path' => '',
                    'created_at'  => now(), 'updated_at' => now(),
                ]);
            }

            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::find($adminId);
    }

    /** A region manager whose scope is exactly the given countries. */
    private function regionManager(array $countryIds, array $slugs): Admin
    {
        $admin = $this->portalAdmin('region', $countryIds[0] ?? null, $slugs);

        $regionId = DB::table('regions')->insertGetId([
            'name'       => 'QA region ' . uniqid(),
            'manager_id' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($countryIds as $countryId) {
            DB::table('region_countries')->insert([
                'region_id' => $regionId, 'country_id' => $countryId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $admin;
    }

    private function platformAdmin(): Admin
    {
        $admin = $this->portalAdmin('admin', null, []);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id'    => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::find($admin->id);
    }

    private function appUser(int $countryId): User
    {
        $suffix = substr(uniqid(), -8);

        $id = DB::table('users')->insertGetId([
            'name'       => 'qa-user-' . $suffix,
            'uid'       => '9' . substr((string) crc32($suffix), 0, 8),
            'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    // ------------------------------------------------------------------
    // 1. region portal / charge-agencies : country derived from the owner
    // ------------------------------------------------------------------

    public function test_a_region_manager_cannot_seed_a_shipping_agency_outside_its_region(): void
    {
        $actor = $this->regionManager(
            [$this->regionCountryA, $this->regionCountryB],
            ['create-shipping-agency', 'browse-shipping-agency']
        );
        $this->actingAs($actor, 'admin');

        $foreignOwner = $this->appUser($this->outsideCountry);
        $name = 'qa-sa-out-' . uniqid();

        $this->post('/region/charge-agencies', [
            'app_owner_id' => $foreignOwner->id,
            'name'         => $name,
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => csrf_token(),
        ]);

        $created = ShippingAgency::withoutGlobalScopes()->where('name', $name)->first();

        $this->assertNull(
            $created,
            'a region manager seeded a live shipping agency into a country outside its own region'
        );
    }

    /**
     * Owner decision #344 (2026-09-29): shipping agencies became view-only
     * for region entirely, including for owners inside the region's own
     * countries. This used to be the "still works" half of the pair above
     * (a region-scoped create must not be broken by the cross-region fix);
     * it is now refused unconditionally by
     * AppearChargerAgencyPortalTrait::shippingAgencyPortalIsReadOnly().
     */
    public function test_the_region_screen_can_no_longer_create_a_shipping_agency_at_all(): void
    {
        $actor = $this->regionManager(
            [$this->regionCountryA, $this->regionCountryB],
            ['create-shipping-agency', 'browse-shipping-agency']
        );
        $this->actingAs($actor, 'admin');

        // Deliberately the SECOND country: a region covers several countries -
        // in scope is not the question any more, region never creates here.
        $owner = $this->appUser($this->regionCountryB);
        $name = 'qa-sa-ok-' . uniqid();

        $response = $this->post('/region/charge-agencies', [
            'app_owner_id' => $owner->id,
            'name'         => $name,
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => csrf_token(),
        ]);

        $this->assertContains($response->getStatusCode(), [403, 404, 405], 'the region has no create route for it (agencies 1.7.5)');
        $created = ShippingAgency::withoutGlobalScopes()->where('name', $name)->first();

        $this->assertNull($created, 'a region manager created a shipping agency - the screen is view-only now (#344)');
    }

    public function test_a_sub_region_manager_can_no_longer_create_a_shipping_agency_either(): void
    {
        // The second legitimate actor type of this portal (portal.type:region,
        // sub_region). Its scope is resolved through parent_id by
        // SubRegionAccount::countriesQuery(), i.e. the same countries as the
        // parent - but owner decision #344 (2026-09-29) made shipping
        // agencies view-only for region regardless of scope, so this create
        // is refused the same as the parent manager's.
        $parent = $this->regionManager([$this->regionCountryA, $this->regionCountryB], []);

        $actor = $this->portalAdmin('sub_region', $this->regionCountryA, ['create-shipping-agency', 'browse-shipping-agency']);
        DB::table('admin_users')->where('id', $actor->id)->update(['parent_id' => $parent->id]);
        $this->actingAs(Admin::find($actor->id), 'admin');

        $owner = $this->appUser($this->regionCountryB);
        $name = 'qa-sa-sub-' . uniqid();

        $response = $this->post('/region/charge-agencies', [
            'app_owner_id' => $owner->id,
            'name'         => $name,
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => csrf_token(),
        ]);

        $this->assertContains($response->getStatusCode(), [403, 404, 405], 'the region has no create route for it (agencies 1.7.5)');
        $created = ShippingAgency::withoutGlobalScopes()->where('name', $name)->first();

        $this->assertNull($created, 'a sub region manager created a shipping agency - the screen is view-only now (#344)');
    }

    public function test_an_existing_agency_is_not_re_homed_by_a_foreign_owner_id(): void
    {
        $actor = $this->regionManager(
            [$this->regionCountryA, $this->regionCountryB],
            ['edit-shipping-agency', 'browse-shipping-agency']
        );
        $this->actingAs($actor, 'admin');

        $owner = $this->appUser($this->regionCountryA);
        $foreignOwner = $this->appUser($this->outsideCountry);

        $agencyId = DB::table('agencies')->insertGetId([
            'type'         => 2,
            'name'         => 'qa-sa-edit-' . uniqid(),
            'app_owner_id' => $owner->id,
            'country_id'   => $this->regionCountryA,
            'status'       => 1,
            'created_at'   => now(), 'updated_at' => now(),
        ]);

        $this->put('/region/charge-agencies/' . $agencyId, [
            'app_owner_id' => $foreignOwner->id,
            'name'         => 'qa-sa-edit-renamed',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            '_token'       => csrf_token(),
        ]);

        $this->assertSame(
            $this->regionCountryA,
            (int) DB::table('agencies')->where('id', $agencyId)->value('country_id'),
            'an existing shipping agency was pushed out of the region through its own edit form'
        );
    }
}
