<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two agency forms #128 did not cover: the platform admin panel
 * (Modules/AgencyApp/Http/Controllers/Admin/AgencyController.php) and the BD portal
 * (gone with the BD panel, B4: its cases left this file). Both read the raw
 * request()->app_owner_id in their saving hook.
 *
 *  - '<id>.6' is not an integer, but MySQL rounds it into the bigint column,
 *    so the agency went to the NEXT user id.
 *  - 'abc' reached SQL and came back as a QueryException (a 500).
 *  - A PUT that does not carry the field at all cleared the owner. The browser
 *    always sends it (laravel-admin's select renders a hidden input of the same
 *    name), so absent is never "cleared".
 *  - The BD edit form has no owner field at all, yet the hook still ran the
 *    ownership bookkeeping (join row, changeUserAgency, is_host) on whatever
 *    app_owner_id was posted, on any user.
 */
class AgencyOwnerIdIsAnIntegerTest extends TestCase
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
            'email' => 'nour-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'nour',
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function insertUser(): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'nour-u-' . uniqid(), 'uid' => random_int(100000, 999999),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function login(string $type, array $attrs = []): int
    {
        $id = $this->insertAdmin(array_merge(['type' => $type], $attrs));
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function agency(int $bdId, ?int $ownerId): int
    {
        return DB::table('agencies')->insertGetId([
            'name' => 'nour-ag-' . uniqid(), 'type' => 1, 'app_owner_id' => $ownerId,
            'bd_id' => $bdId, 'coins' => 0, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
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

    private function assertRefusedOn(string $field, $response, string $why): void
    {
        $this->assertInstanceOf(
            \Illuminate\Http\RedirectResponse::class,
            $response,
            $why . ' - got ' . (is_object($response) ? get_class($response) . ($response instanceof \Throwable ? ': ' . $response->getMessage() : '') : gettype($response))
        );
        $errors = $response->getSession()?->get('errors');
        $this->assertNotNull($errors, $why);
        $this->assertTrue($errors->has($field), $why);
    }

    private function owner(int $agencyId): ?int
    {
        $v = DB::table('agencies')->where('id', $agencyId)->value('app_owner_id');

        return $v === null ? null : (int) $v;
    }

    // ------------------------------------------------------------ admin panel

    public function test_admin_refuses_a_fractional_owner_id_instead_of_rounding_it_into_the_next_user(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $next = $this->insertUser();
        $agencyId = $this->agency($bd, $owner);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => $owner . '.6', 'name' => 'nour-frac', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertRefusedOn('app_owner_id', $response, 'a non-integer owner id must be refused');
        $this->assertSame($owner, $this->owner($agencyId));
        $this->assertNotSame($agencyId, (int) DB::table('users')->where('id', $next)->value('agency_id'));
    }

    public function test_admin_turns_a_non_numeric_owner_id_into_a_form_error(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $agencyId = $this->agency($bd, null);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => 'abc', 'name' => 'nour-abc', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertRefusedOn('app_owner_id', $response, "'abc' must be a form error, not a 500");
        $this->assertNull($this->owner($agencyId));
    }

    public function test_admin_update_without_the_owner_field_keeps_the_owner(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $agencyId = $this->agency($bd, $owner);

        $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'name' => 'nour-absent', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertSame($owner, $this->owner($agencyId));
    }

    /** Reverse risk: the browser's cleared field still vacates the seat. */
    public function test_admin_cleared_owner_field_still_vacates_the_seat(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $agencyId = $this->agency($bd, $owner);

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => '', 'name' => 'nour-clear', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'));
        $this->assertNull($this->owner($agencyId));
    }

    /** Reverse risk: a normal integer owner is still assigned. */
    public function test_admin_integer_owner_is_still_assigned(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $agencyId = $this->agency($bd, $this->insertUser());
        $newOwner = $this->insertUser();

        $response = $this->drive('PUT', '/admin/agencies/' . $agencyId,
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $newOwner, 'name' => 'nour-int', 'status' => 1],
            fn () => app(AdminAgencyController::class)->update($agencyId));

        $this->assertNull($response->getSession()?->get('errors'));
        $this->assertSame($newOwner, $this->owner($agencyId));
    }


    // ------------------------------------------- #100 review: create hardening

    private function missingUserId(): int
    {
        return (int) DB::table('users')->max('id') + 100000;
    }

    public function test_admin_create_refuses_an_owner_that_is_not_a_user(): void
    {
        $this->login('admin');
        $bd = $this->insertAdmin(['type' => 'bd']);
        $before = (int) DB::table('agencies')->max('id');

        $response = $this->drive('POST', '/admin/agencies',
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $this->missingUserId(), 'name' => 'nour-ghost', 'status' => 1],
            fn () => app(AdminAgencyController::class)->store());

        $this->assertRefusedOn('app_owner_id', $response, 'an owner id with no user behind it must be refused');
        $this->assertFalse(DB::table('agencies')->where('id', '>', $before)->exists());
    }

    /**
     * agency_manger_id is a hidden field with no value, so whatever the POST
     * carried was stored. AuthorizesAgencyAccess::managesAgency() treated it as
     * full access to the agency (salaries, reports, USD wallet, ranking). The
     * owner decision of 2026-09-18 (#100) settled who holds it: the agency's
     * OWNER, derived from app_owner_id by Modules\AgencyApp\Traits\AgencyManagerMirrorsOwner.
     * So creating an agency grants it to the owner and to nobody else - not the
     * forged value, not the creator.
     */
    public function test_admin_create_grants_agency_manger_id_to_the_owner_only(): void
    {
        $managerUser = $this->insertUser();
        $this->login('admin', ['app_id' => (string) $managerUser]);
        $bd = $this->insertAdmin(['type' => 'bd']);
        $owner = $this->insertUser();
        $forged = $this->insertUser();

        $response = $this->drive('POST', '/admin/agencies',
            ['bd_id' => (string) $bd, 'app_owner_id' => (string) $owner, 'agency_manger_id' => (string) $forged, 'name' => 'nour-mgr', 'phone' => '100000000', 'status' => 1],
            fn () => app(AdminAgencyController::class)->store());

        $this->assertNotInstanceOf(\Throwable::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $row = DB::table('agencies')->where('app_owner_id', $owner)->first(['id', 'agency_manger_id']);
        $this->assertNotNull($row, 'the agency must still be created');
        $this->assertSame($owner, (int) $row->agency_manger_id, 'neither the forged value nor the creator may be granted manager access - only the owner');
    }

}
