<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController as AdminShippingAgencyController;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\web\RequestAgencyController as AdminRequestAgencyController;
use Modules\AgencyApp\Http\Controllers\web\RequestAgencyFilterationController as AdminRequestAgencyFilterationController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController as CountryAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgencyController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#136.
 *
 * managesAgency() (AuthorizesAgencyAccess) treated agencies.agency_manger_id
 * as full access to the agency: salaries, reports, the USD wallet, ranking. No
 * form may write it from the request, on any screen bound to the agencies
 * table.
 *
 * Proven before the fix: an admin create carrying _edit_inline skipped the
 * saving hook that nulls it; the country and region portals posted it as a
 * hidden field on create and edit; the request-agency screens rendered it as
 * a plain number input.
 *
 * #100 (2026-09-18) then settled who holds the capability: the agency's OWNER.
 * The column mirrors app_owner_id now (Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner,
 * chk_agencies_manager_is_owner), so what these tests assert is no longer
 * "NULL" but "the owner, never what the request asked for" - an agency with a
 * vacant owner seat still reads NULL, because nobody holds it.
 */
class AgencyManagerIdIsNeverWrittenFromRequestTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
    }

    private function insertAdmin(array $attrs): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'karim136-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'karim136',
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function insertCountry(): int
    {
        return DB::table('countries')->insertGetId([
            'name' => 'karim136-c-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertUser(?int $countryId = null): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'karim136-u-' . uniqid(), 'uid' => random_int(100000, 999999),
            'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function login(string $type, array $attrs = []): int
    {
        $id = $this->insertAdmin(array_merge(['type' => $type], $attrs));
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        session(['area_manager_id' => $id]);
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function loginRegionManager(int $countryId): int
    {
        $id = $this->login('region', ['country_id' => 0]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'karim136-r-' . uniqid(), 'manager_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function agency(array $attrs): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name' => 'karim136-ag-' . uniqid(), 'type' => 1, 'coins' => 0, 'is_frozen' => 0,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function drive(string $method, string $uri, array $data, callable $action)
    {
        $request = \Illuminate\Http\Request::create($uri, $method, $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return $action();
        } catch (\Throwable $e) {
            return $e;
        }
    }

    private function describe($response): string
    {
        if ($response instanceof \Throwable) {
            return get_class($response) . ': ' . $response->getMessage();
        }

        return is_object($response) ? get_class($response) : gettype($response);
    }

    private function assertNotThrown($response): void
    {
        $this->assertNotInstanceOf(\Throwable::class, $response, $this->describe($response));

        if ($response instanceof \Illuminate\Http\RedirectResponse) {
            $errors = $response->getSession()?->get('errors');
            $this->assertNull($errors, 'the form refused the save: ' . ($errors ? json_encode($errors->toArray()) : ''));
        }
    }

    private function managerOfAgencyNamed(string $name)
    {
        $row = DB::table('agencies')->where('name', $name)->first(['id', 'agency_manger_id']);
        $this->assertNotNull($row, 'the agency must still be created');

        return $row->agency_manger_id;
    }

    private function managerOf(int $agencyId): ?int
    {
        $v = DB::table('agencies')->where('id', $agencyId)->value('agency_manger_id');

        return $v === null ? null : (int) $v;
    }

    // ------------------------------------------------------------ admin panel

    public function test_admin_create_refuses_the_inline_edit_flag(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $forged = $this->insertUser();
        $name = 'karim136-inline-' . uniqid();

        $response = $this->drive('POST', '/admin/agencies',
            ['_edit_inline' => 'true', 'bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $forged, 'name' => $name],
            fn () => app(AdminAgencyController::class)->store());

        $this->assertNotInstanceOf(\Throwable::class, $response, $this->describe($response));
        $this->assertSame(422, $response->getStatusCode(), 'there is no inline create: the flag only disables the saving hook');
        $this->assertFalse(DB::table('agencies')->where('name', $name)->exists(), 'a refused create writes nothing');
    }

    public function test_admin_create_refuses_the_editable_flag(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $name = 'karim136-editable-' . uniqid();

        $response = $this->drive('POST', '/admin/agencies',
            ['_editable' => '1', 'bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser(), 'name' => $name],
            fn () => app(AdminAgencyController::class)->store());

        $this->assertNotInstanceOf(\Throwable::class, $response, $this->describe($response));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(DB::table('agencies')->where('name', $name)->exists());
    }

    public function test_admin_edit_leaves_agency_manger_id_on_the_owner(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $agencyId = $this->agency(['bd_id' => $bd, 'app_owner_id' => $owner, 'agency_manger_id' => $owner]);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser(), 'name' => 'karim136-edit', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertNotThrown($response);
        $this->assertSame($owner, $this->managerOf($agencyId));
    }

    public function test_admin_inline_switch_with_an_array_value_is_a_422_not_a_500(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $agencyId = $this->agency(['bd_id' => $bd, 'app_owner_id' => $this->insertUser()]);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['_edit_inline' => 'true', 'is_frozen' => ['1']],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertNotInstanceOf(\Throwable::class, $response, $this->describe($response));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));
    }

    /** Reverse risk: the grid switch still freezes. */
    public function test_admin_inline_switch_still_freezes(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $agencyId = $this->agency(['bd_id' => $bd, 'app_owner_id' => $this->insertUser()]);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['_edit_inline' => 'true', 'is_frozen' => '1'],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertNotInstanceOf(\Throwable::class, $response, $this->describe($response));
        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));
    }

    public function test_admin_shipping_agency_create_grants_agency_manger_id_to_the_owner_only(): void
    {
        $this->login('admin');
        $name = 'karim136-ship-' . uniqid();
        $owner = $this->insertUser();

        $response = $this->drive('POST', '/admin/charge-agencies',
            ['app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser(), 'name' => $name, 'type' => 2],
            fn () => app(AdminShippingAgencyController::class)->store());

        $this->assertNotThrown($response);
        $row = DB::table('agencies')->where('name', $name)->first(['agency_manger_id']);
        $this->assertNotNull($row, 'the shipping agency must still be created');
        $this->assertSame($owner, (int) $row->agency_manger_id, 'the shipping agency mirrors its own owner, never the posted value');
    }

    // --------------------------------------------------------- country portal

    public function test_country_portal_create_grants_agency_manger_id_to_the_owner_only(): void
    {
        $country = $this->insertCountry();
        $this->login('country', ['country_id' => $country]);
        $bd = $this->insertAdmin(['type' => 'bd', 'country_id' => $country]);
        $name = 'karim136-country-create-' . uniqid();
        $owner = $this->insertUser($country);

        $response = $this->drive('POST', '/country/agencies',
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser($country), 'name' => $name, 'status' => 1],
            fn () => app(CountryAgencyController::class)->store());

        $this->assertNotThrown($response);
        $this->assertSame($owner, (int) $this->managerOfAgencyNamed($name), 'the owner, never the account the country portal asked for');
    }

    public function test_country_portal_edit_leaves_agency_manger_id_untouched(): void
    {
        $country = $this->insertCountry();
        $this->login('country', ['country_id' => $country]);
        $bd = $this->insertAdmin(['type' => 'bd', 'country_id' => $country]);
        $owner = $this->insertUser($country);
        $agencyId = $this->agency(['bd_id' => $bd, 'app_owner_id' => $owner, 'country_id' => $country, 'agency_manger_id' => null]);

        $response = $this->drive('PUT', '/country/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser($country), 'name' => 'karim136-country-edit', 'status' => 1],
            fn () => app(CountryAgencyController::class)->update($agencyId));

        $this->assertNotThrown($response);
        $this->assertSame('karim136-country-edit', DB::table('agencies')->where('id', $agencyId)->value('name'), 'the edit itself must still save');
        $this->assertSame($owner, $this->managerOf($agencyId), 'a country manager must not grant itself manager access - the save mirrors the owner');
    }

    // ---------------------------------------------------------- region portal
    //
    // SUPERSEDED by owner decision #344 (2026-09-29): Modules\AdminPositions\Region\Http\
    // Controllers\AgencyController::agencyPortalIsReadOnly() is true, so
    // store()/update() both abort 403 before either ever reaches a save -
    // there is no longer a region write path left to prove the
    // agency_manger_id-follows-the-owner protection through. The country
    // tests right above this section still exercise that protection for
    // real; these two now pin the refusal itself.

    public function test_region_portal_create_is_refused_since_344_made_the_portal_read_only(): void
    {
        $country = $this->insertCountry();
        $this->loginRegionManager($country);
        $bd = $this->insertAdmin(['type' => 'bd', 'country_id' => $country]);
        $name = 'karim136-region-create-' . uniqid();
        $owner = $this->insertUser($country);

        $response = $this->drive('POST', '/region/agencies',
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser($country), 'name' => $name, 'status' => 1],
            fn () => app(RegionAgencyController::class)->store());

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $response, $this->describe($response));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertFalse(
            DB::table('agencies')->where('name', $name)->exists(),
            'a refused create must not have written any agency at all'
        );
    }

    public function test_region_portal_edit_is_refused_since_344_made_the_portal_read_only(): void
    {
        $country = $this->insertCountry();
        $this->loginRegionManager($country);
        $bd = $this->insertAdmin(['type' => 'bd', 'country_id' => $country]);
        $owner = $this->insertUser($country);
        $agencyId = $this->agency(['bd_id' => $bd, 'app_owner_id' => $owner, 'country_id' => $country, 'agency_manger_id' => $owner]);

        $response = $this->drive('PUT', '/region/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $this->insertUser($country), 'name' => 'karim136-region-edit', 'status' => 1],
            fn () => app(RegionAgencyController::class)->update($agencyId));

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $response, $this->describe($response));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertNotSame(
            'karim136-region-edit',
            DB::table('agencies')->where('id', $agencyId)->value('name'),
            'a refused edit must not have saved'
        );
        $this->assertSame($owner, $this->managerOf($agencyId), 'and the manager must stay exactly what it was');
    }

    // ------------------------------------------------- request-agency screens

    /**
     * These screens have no create route since 554bef8d (#139): a request
     * becomes an agency only through AcceptAgencyAction, so nothing here can
     * write agency_manger_id on create.
     */
    public function test_admin_request_agency_create_grants_agency_manger_id_to_nobody(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class);

        \Illuminate\Support\Facades\Route::getRoutes()->match(\Illuminate\Http\Request::create('/admin/request-agencies', 'POST'));
    }

    public function test_admin_request_agency_edit_leaves_agency_manger_id_untouched(): void
    {
        $this->login('admin');
        $agencyId = $this->agency(['status' => 0, 'agency_manger_id' => null]);

        $response = $this->drive('PUT', '/admin/request-agencies/' . $agencyId,
            ['name' => 'karim136-req-edit', 'agency_manger_id' => (string) $this->insertUser()],
            fn () => app(AdminRequestAgencyController::class)->update($agencyId));

        $this->assertNotThrown($response);
        $this->assertSame('karim136-req-edit', DB::table('agencies')->where('id', $agencyId)->value('name'), 'the edit itself must still save');
        $this->assertNull($this->managerOf($agencyId));
    }

    /**
     * These screens have no create route since 554bef8d (#139): a request
     * becomes an agency only through AcceptAgencyAction, so nothing here can
     * write agency_manger_id on create.
     */
    public function test_admin_request_agency_filteration_create_grants_agency_manger_id_to_nobody(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class);

        \Illuminate\Support\Facades\Route::getRoutes()->match(\Illuminate\Http\Request::create('/admin/request-agencies-filteration', 'POST'));
    }

    public function test_admin_request_agency_filteration_edit_leaves_agency_manger_id_on_the_owner(): void
    {
        $this->login('admin');
        $owner = $this->insertUser();
        $agencyId = $this->agency(['status' => 0, 'app_owner_id' => $owner, 'agency_manger_id' => $owner]);

        $response = $this->drive('PUT', '/admin/request-agencies-filteration/' . $agencyId,
            ['name' => 'karim136-reqf-edit', 'agency_manger_id' => (string) $this->insertUser()],
            fn () => app(AdminRequestAgencyFilterationController::class)->update($agencyId));

        $this->assertNotThrown($response);
        $this->assertSame('karim136-reqf-edit', DB::table('agencies')->where('id', $agencyId)->value('name'), 'the edit itself must still save');
        $this->assertSame($owner, $this->managerOf($agencyId));
    }

    /**
     * The behavioural tests above drive the screens that exist today. A form
     * field is what lets laravel-admin write a posted column at all
     * (Form::prepareInsert()/prepareUpdate() keep only declared fields), so
     * none may be declared for agency_manger_id: it is derived from the owner
     * and never posted (#100).
     */
    public function test_no_admin_form_declares_an_agency_manger_id_field(): void
    {
        $offenders = [];

        foreach (['app', 'Modules'] as $root) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root), \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                foreach (file($file->getPathname()) as $n => $line) {
                    if (preg_match('/\$(form|row)\b.*->\w+\(\s*[\'"]agency_manger_id[\'"]/', $line)) {
                        $offenders[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . ':' . ($n + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, 'agency_manger_id is writable from the request again (#136)');
    }
}
