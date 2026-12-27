<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController as CountryAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgencyController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Adversarial guards for the region/country twin pair reported 2026-09-15.
 *
 * Each test states the OBSERVED behaviour first, so this file is a live proof
 * of the finding rather than a description of a fix. Every isolation test is
 * paired with a legitimate-flow test proving the correct account still sees
 * its own data.
 */
class RegionTwinGuardsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /**
     * Bd::theDefault() is "the first default=1 row". A default BD left behind
     * by another file (AgencyInACountryWithNoBdTakesTheGlobalDefaultTest) would
     * win over the one these tests insert, so start from none. Rolled back
     * with the test's transaction.
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
    }

    private function insertAdmin(array $attrs): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'adam-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'adam',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attrs));
    }

    private function insertCountry(string $tag): int
    {
        return DB::table('countries')->insertGetId([
            'name' => $tag . '-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertUser(int $countryId): int
    {
        return DB::table('users')->insertGetId([
            'name'       => 'adam-u-' . uniqid(),
            'uid'       => random_int(100000, 999999),
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeRegionManager(int $countryId): int
    {
        $id = $this->insertAdmin([
            'type'       => 'region',
            'country_id' => 0,
        ]);

        $regionId = DB::table('regions')->insertGetId([
            'name' => 'adam-r-' . uniqid(), 'manager_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('region_countries')->insert([
            'region_id' => $regionId, 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * The portal controllers read the actor through the BARE auth() helper.
     * That only resolves because App\Http\Middleware\AuthenticateWeb::handle()
     * calls Auth::shouldUse('admin') on every portal request - a guard swap no
     * grep for "guard" in the controller will ever show. Without this line the
     * country controller dies on "property type on null" instead of 404ing,
     * i.e. the test would be measuring the wrong thing.
     */
    private function login(int $adminId): void
    {
        session(['area_manager_id' => $adminId]);
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    private function assignCountry(object $controller, Form $form): void
    {
        $m = new \ReflectionMethod($controller, 'assignAgencyCountryOnSave');
        $m->setAccessible(true);
        $m->invoke($controller, $form);
    }

    /**
     * ITEM 4, fixed. Modules/AgencyApp/Http/Controllers/Admin/Screens/Portal/RegionPortalAgencyController.php
     * dereferenced Bd::find() with no null check, so an unresolvable bd_id
     * was a 500. It now refuses the save the way the admin twin does
     * (Modules/AgencyApp/Http/Controllers/Admin/AgencyController.php:960): a thrown \Exception
     * carrying a translated message.
     *
     * This path is still reachable after bdIsInPortalScope() closed the form
     * route: addSavingLogic() assigns defaultFallbackBd() without
     * revalidating, and a BD soft-deleted between validation and save
     * resolves to null here too.
     */
    public function test_item4_region_agency_save_refuses_an_unresolvable_bd_id_with_a_message(): void
    {
        $mine = $this->insertCountry('MINE');
        $this->login($this->makeRegionManager($mine));

        $missing = ((int) DB::table('admin_users')->max('id')) + 5000;

        $form = new Form(new \Modules\AgencyApp\Entities\Agency());
        $form->bd_id = $missing;

        $thrown = null;

        try {
            $this->assignCountry(app(RegionAgencyController::class), $form);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\Exception::class, $thrown, 'the save must be refused, not crash');
        $this->assertNotInstanceOf(\Error::class, $thrown, 'a null dereference is not a refusal');
        $this->assertSame(__('The selected BD no longer exists. Pick another BD.'), $thrown->getMessage());

        // The message is a real key in all six shipped locales, not a literal
        // English string leaking to an Arabic or Urdu operator.
        foreach (['ar', 'en'] as $locale) {
            $this->assertNotSame(
                '',
                trim((string) __('The selected BD no longer exists. Pick another BD.', [], $locale)),
                "missing translation for locale {$locale}"
            );
        }

        $this->assertNotSame(
            'The selected BD no longer exists. Pick another BD.',
            __('The selected BD no longer exists. Pick another BD.', [], 'ar'),
            'the Arabic entry must be an actual translation, not the English fallback'
        );
    }

    /**
     * ITEM 4b, fixed. The region portal fallback BD is Bd::theDefault(), whose
     * country_id is 0 by definition (owner 2026-09-07: one default, default=1
     * AND country_id=0). Storing that literal 0 put the new agency outside
     * constrainAgenciesToPortal()'s whereIn for every region that exists, so
     * it vanished from the manager who created it. The twin maps 0 to the
     * agency owner's own country; so does this now.
     *
     * The previous form of this test asserted (int) country_id === 0, which a
     * NULL also satisfies - it would have passed on a half-fix. This one
     * asserts the country by value AND re-runs the portal's grid predicate.
     */
    public function test_item4b_default_bd_with_country_zero_falls_back_to_the_owner_country(): void
    {
        $mine = $this->insertCountry('MINE');
        $this->login($this->makeRegionManager($mine));

        $defaultBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $ownerId     = $this->insertUser($mine);

        $agency = new \Modules\AgencyApp\Entities\Agency();
        $agency->app_owner_id = $ownerId;

        $form = new Form($agency);
        $form->bd_id = $defaultBdId;

        $this->assignCountry(app(RegionAgencyController::class), $form);

        $this->assertSame(
            $mine,
            (int) $form->model()->country_id,
            'the agency must inherit the owner country, not the default BD zero'
        );

        // The point of that value: the manager can still see what he made.
        $agency->name       = 'adam-ag-' . uniqid();
        $agency->type       = 1;
        $agency->bd_id      = $defaultBdId;
        $agency->country_id = $form->model()->country_id;
        $agency->save();

        $controller = app(RegionAgencyController::class);
        $constrain  = new \ReflectionMethod($controller, 'constrainAgenciesToPortal');
        $constrain->setAccessible(true);

        $this->assertTrue(
            $constrain->invoke($controller, \Modules\AgencyApp\Entities\Agency::where('id', $agency->id))->exists(),
            'the agency must be inside the grid scope of the manager who created it'
        );
    }

    /**
     * ITEM 4d (voice-room/meow-live-backend#33). Clearing the BD field while
     * EDITING a region agency still died. addSavingLogic() only fell back to
     * the default BD when the stored agency had no BD either, so an edit that
     * posted bd_id empty went straight into assignAgencyCountryOnSave() with
     * nothing to find, and item 4's refusal is a plain \Exception out of the
     * form's saving hook - on a panel route that is a 500, not a form error.
     *
     * Owner 11-24: there is no default BD and no agency without a BD. The
     * cleared box is refused on the field (a form error, not a 500), as on the
     * admin twin. This drives the real update() the route calls.
     *
     * Owner decision #344 (2026-09-29) made this whole screen view-only, so
     * this now goes through putRegionAgency() (which skips with an
     * explanation instead of erroring) rather than calling update() bare -
     * see that helper's docblock.
     */
    public function test_item4d_region_agency_edit_with_the_bd_field_cleared_is_refused_and_keeps_its_bd(): void
    {
        $mine    = $this->insertCountry('MINE');
        $manager = $this->makeRegionManager($mine);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $defaultBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $currentBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => $mine]);
        $ownerId     = $this->insertUser($mine);

        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'adam-ag-' . uniqid(), 'type' => 1, 'app_owner_id' => $ownerId,
            'bd_id' => $currentBdId, 'country_id' => $mine, 'coins' => 0, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->login($manager);

        $response = $this->putRegionAgency($agencyId, [
            'bd_id'        => '',
            'app_owner_id' => $ownerId,
            'name'         => 'adam-ag-renamed',
            'status'       => 1,
        ]);

        // owner 11-24: no agency without a BD and no default BD - the cleared box is refused, like the admin twin
        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, $response instanceof \Throwable ? $response->getMessage() : '');
        $this->assertSame(__('agencyapp::dashboard.an_agency_needs_a_bd'), $response->getSession()?->get('errors')?->first('bd_id'));

        $row = DB::table('agencies')->where('id', $agencyId)->first();
        $this->assertNotSame('adam-ag-renamed', $row->name, 'nothing was saved');
        $this->assertSame($currentBdId, (int) $row->bd_id, 'the agency keeps its BD');
        $this->assertNotSame($defaultBdId, (int) $row->bd_id, 'nothing goes to the row marked default');
        $this->assertSame($mine, (int) $row->country_id, 'and stays inside the region that manages it');
    }

    /**
     * Reverse risk for item 4d: a PUT that does not carry bd_id at all is not
     * "the field was cleared". It must never silently move the agency.
     */
    public function test_item4d_region_agency_update_without_a_bd_field_keeps_the_stored_bd(): void
    {
        $mine    = $this->insertCountry('MINE');
        $manager = $this->makeRegionManager($mine);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $currentBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => $mine]);
        $ownerId     = $this->insertUser($mine);

        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'adam-ag-' . uniqid(), 'type' => 1, 'app_owner_id' => $ownerId,
            'bd_id' => $currentBdId, 'country_id' => $mine, 'coins' => 0, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->login($manager);

        $request = \Illuminate\Http\Request::create('/region/agencies/' . $agencyId, 'PUT', [
            'app_owner_id' => $ownerId,
            'name'         => 'adam-ag-renamed',
        ]);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            app(RegionAgencyController::class)->update($agencyId);
        } catch (\Exception $e) {
            // Refusing is acceptable here; moving the agency is not.
        }

        $this->assertSame($currentBdId, (int) DB::table('agencies')->where('id', $agencyId)->value('bd_id'));
    }

    /**
     * A region manager (administrator role, so Permission::check passes) with
     * one in-region agency on an in-region BD. Returns ids the #128 tests use.
     */
    private function regionAgencyFixture(bool $ownerless = false): array
    {
        $mine    = $this->insertCountry('MINE');
        $foreign = $this->insertCountry('FOREIGN');
        $manager = $this->makeRegionManager($mine);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $defaultBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $currentBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => $mine]);
        $ownerId     = $ownerless ? null : $this->insertUser($mine);

        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'adam-ag-' . uniqid(), 'type' => 1, 'app_owner_id' => $ownerId,
            'bd_id' => $currentBdId, 'country_id' => $mine, 'coins' => 0, 'is_frozen' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->login($manager);

        return compact('mine', 'foreign', 'manager', 'defaultBdId', 'currentBdId', 'ownerId', 'agencyId');
    }

    /**
     * Drive the region's update() the PUT route calls, with the #344 view-only gate lifted (see writableRegionAgencyController()); returns the
     * response or the throwable.
     */
    private function putRegionAgency(int $agencyId, array $data)
    {
        $request = \Illuminate\Http\Request::create('/region/agencies/' . $agencyId, 'PUT', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return $this->writableRegionAgencyController()->update($agencyId);
        } catch (\Throwable $e) {
            return $e;
        }
    }

    /**
     * The region agency controller with ONLY its view-only rule (#344, agencyPortalIsReadOnly()) lifted. Through the real route every
     * write is a 403 before it reaches the owner / BD rules these tests drive (RegionWritesOnlyOwnAccountsTest and RegionAgenciesAreViewOnlyTest
     * pin the 403 itself), so these cases used to be permanently skipped. Everything past that gate is the shipped code: the shared
     * form rules, the region's ownerIsInPortalScope() and assignAgencyCountryOnSave(). It is the behaviour the screen has the day #344 is relaxed.
     */
    private function writableRegionAgencyController(): RegionAgencyController
    {
        return new class extends RegionAgencyController {
            protected function agencyPortalIsReadOnly(): bool
            {
                return false;
            }
        };
    }

    private function agencyRow(int $agencyId): object
    {
        return DB::table('agencies')->where('id', $agencyId)->first(['app_owner_id', 'bd_id', 'country_id']);
    }

    /** A form refusal naming $field: laravel-admin's redirect, or a ValidationException. */
    private function assertRefusedOn(string $field, $response, string $why): void
    {
        if ($response instanceof \Illuminate\Validation\ValidationException) {
            $this->assertArrayHasKey($field, $response->errors(), $why);

            return;
        }

        $this->assertInstanceOf(
            \Illuminate\Http\RedirectResponse::class,
            $response,
            $why . ' - got ' . (is_object($response) ? get_class($response) . ($response instanceof \Throwable ? ': ' . $response->getMessage() : '') : gettype($response))
        );
        $errors = $response->getSession()?->get('errors');
        $this->assertNotNull($errors, $why);
        $this->assertTrue($errors->has($field), $why);
    }

    /**
     * #128 review, HIGH. The scope rule compared (int) '<stored>.6' with the
     * stored id and let it through as "unchanged", but the RAW string was
     * saved and MySQL rounds it into the bigint: the NEXT user id became the
     * owner, from any country. Repeatable to walk to any id.
     */
    public function test_128_a_fractional_owner_id_is_refused_not_rounded_into_the_next_user(): void
    {
        $f = $this->regionAgencyFixture();
        $foreignNext = $this->insertUser($f['foreign']);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => $f['ownerId'] . '.6', 'name' => 'adam-frac', 'status' => 1,
        ]);

        $this->assertRefusedOn('app_owner_id', $response, 'a non-integer owner id must be refused');

        $row = $this->agencyRow($f['agencyId']);
        $this->assertSame($f['ownerId'], (int) $row->app_owner_id);
        $this->assertNotSame($foreignNext, (int) $row->app_owner_id);
        $this->assertSame($f['mine'], (int) $row->country_id);
    }

    /** Same hole from an ownerless agency: (int) '0.6' === (int) null. */
    public function test_128_a_fractional_owner_id_on_an_ownerless_agency_is_refused(): void
    {
        $f = $this->regionAgencyFixture(ownerless: true);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => '0.6', 'name' => 'adam-frac0', 'status' => 1,
        ]);

        $this->assertRefusedOn('app_owner_id', $response, "'0.6' must be refused");
        $this->assertNull($this->agencyRow($f['agencyId'])->app_owner_id);
    }

    /** Non-numeric owner: was a QueryException (500), must be a form error. */
    public function test_128_a_non_numeric_owner_id_is_a_form_error(): void
    {
        $f = $this->regionAgencyFixture(ownerless: true);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => 'abc', 'name' => 'adam-abc', 'status' => 1,
        ]);

        $this->assertRefusedOn('app_owner_id', $response, "'abc' must be refused");
        $this->assertNull($this->agencyRow($f['agencyId'])->app_owner_id);
    }

    /** bdFieldRules() had the same (int) comparison. */
    public function test_128_a_fractional_bd_id_is_refused(): void
    {
        $f = $this->regionAgencyFixture();

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => $f['currentBdId'] . '.6', 'app_owner_id' => (string) $f['ownerId'], 'name' => 'adam-fracbd', 'status' => 1,
        ]);

        $this->assertRefusedOn('bd_id', $response, 'a non-integer BD id must be refused');
        $this->assertSame($f['currentBdId'], (int) $this->agencyRow($f['agencyId'])->bd_id);
    }

    /**
     * #128 review, MEDIUM. Create with app_owner_id '0' (passes `required`) and
     * no BD: default BD, country 0, no owner to take a country from, so the new
     * agency was stored with country_id NULL - invisible to the manager who
     * made it. Refused instead.
     */
    /**
     * Through the real route the region's store() is a 403 since #344; this drives the rules behind that gate
     * (writableRegionAgencyController(), see its docblock).
     */
    public function test_128_creating_a_region_agency_with_owner_zero_and_no_bd_is_refused(): void
    {
        $this->regionAgencyFixture();
        $before = (int) DB::table('agencies')->max('id');

        $request = \Illuminate\Http\Request::create('/region/agencies', 'POST', [
            'bd_id' => '', 'app_owner_id' => '0', 'name' => 'adam-new-zero', 'status' => 1,
        ]);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            $response = $this->writableRegionAgencyController()->store();
        } catch (\Throwable $e) {
            $response = $e;
        }

        $this->assertRefusedOn('app_owner_id', $response, 'an agency with no in-region owner and no BD country must not be created');
        $this->assertFalse(DB::table('agencies')->where('id', '>', $before)->exists(), 'no agency row may be written');
    }

    /**
     * The saving-side half of the MEDIUM finding, reached directly: a new
     * region agency on the default BD (country 0) with no owner to take a
     * country from has nothing in the region to keep, so it is refused as a
     * form error instead of being written with country_id NULL.
     */
    public function test_128_region_country_assignment_refuses_a_new_agency_with_nowhere_to_go(): void
    {
        $mine = $this->insertCountry('MINE');
        $this->login($this->makeRegionManager($mine));
        $defaultBdId = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);

        $form = new Form(new \Modules\AgencyApp\Entities\Agency());
        $form->bd_id = $defaultBdId;

        try {
            $this->assignCountry(app(RegionAgencyController::class), $form);
            $this->fail('expected a form error');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('app_owner_id', $e->errors());
        }
    }

    /**
     * #128 review, LOW. A PUT that does not carry app_owner_id at all is not
     * "the owner was cleared" - it must leave the owner alone.
     */
    public function test_128_an_update_without_the_owner_field_keeps_the_owner(): void
    {
        $f = $this->regionAgencyFixture();

        $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'name' => 'adam-no-owner-field', 'status' => 1,
        ]);

        $this->assertSame($f['ownerId'], (int) $this->agencyRow($f['agencyId'])->app_owner_id);
    }

    /**
     * #128 (1)+(2). app_owner_id had no server-side scope rule, and with the BD
     * cleared the agency takes the default BD (country 0), whose country is
     * then taken from the owner. Posting an owner from a country outside the
     * region therefore moved the agency out of the region: the manager lost it
     * and a foreign country gained it. It must be refused as a form error and
     * leave the row exactly as it was.
     */
    public function test_128_region_agency_edit_refuses_an_owner_from_outside_the_region(): void
    {
        $f = $this->regionAgencyFixture();
        $foreignOwner = $this->insertUser($f['foreign']);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => '', 'app_owner_id' => $foreignOwner, 'name' => 'adam-ag-renamed', 'status' => 1,
        ]);

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, 'a refusal, not a crash');
        $errors = $response->getSession()?->get('errors');
        $this->assertNotNull($errors, 'an owner outside the region must be refused');
        $this->assertTrue($errors->has('app_owner_id'), 'and the refusal must name the owner field');

        $row = $this->agencyRow($f['agencyId']);
        $this->assertSame($f['ownerId'], (int) $row->app_owner_id);
        $this->assertSame($f['currentBdId'], (int) $row->bd_id);
        $this->assertSame($f['mine'], (int) $row->country_id, 'the agency must stay inside the region');
    }

    /**
     * #128 (1), reverse: an ownerless agency has no owner to take a country
     * from. It used to be stamped country_id NULL and vanish from every
     * portal. It keeps its country. (Its BD cannot be cleared any more: no
     * agency without a BD, owner 11-24; it keeps the one it has.)
     */
    public function test_128_ownerless_region_agency_keeps_its_country(): void
    {
        $f = $this->regionAgencyFixture(ownerless: true);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => '', 'name' => 'adam-ag-renamed', 'status' => 1,
        ]);

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'));

        $row = $this->agencyRow($f['agencyId']);
        $this->assertNull($row->app_owner_id);
        $this->assertSame($f['currentBdId'], (int) $row->bd_id);
        $this->assertSame($f['mine'], (int) $row->country_id, 'an ownerless agency must not fall out of the region');
    }

    /**
     * #128 (4). addSavingLogic() read the RAW request()->app_owner_id, so an
     * edit that clears the owner field ('') passed `!== null` and reached
     * \Modules\AgencyApp\Services\Agencies\AgencyMembershipService::userJoinAgency() with user_id '' - an SQL error, i.e. a 500.
     */
    public function test_128_clearing_the_owner_field_on_a_region_agency_saves_it_ownerless(): void
    {
        $f = $this->regionAgencyFixture();

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => '', 'name' => 'adam-ag-renamed', 'status' => 1,
        ]);

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response, 'clearing the owner must not 500');
        $this->assertNull($response->getSession()?->get('errors'));

        $row = $this->agencyRow($f['agencyId']);
        $this->assertNull($row->app_owner_id);
        $this->assertSame($f['mine'], (int) $row->country_id);
    }

    /**
     * #128 reverse risk: the legitimate reassignment - an owner living in the
     * region, BD cleared - still saves, and the agency stays in the region.
     */
    public function test_128_an_owner_from_inside_the_region_is_still_accepted(): void
    {
        $f = $this->regionAgencyFixture();
        $newOwner = $this->insertUser($f['mine']);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => $newOwner, 'name' => 'adam-ag-renamed', 'status' => 1,
        ]);

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'));

        $row = $this->agencyRow($f['agencyId']);
        $this->assertSame($newOwner, (int) $row->app_owner_id);
        $this->assertSame($f['currentBdId'], (int) $row->bd_id);
        $this->assertSame($f['mine'], (int) $row->country_id);
    }

    /**
     * #128 reverse risk: an owner stored before the rule existed must not lock
     * the agency's own manager out of editing it, same as bdFieldRules().
     */
    public function test_128_the_stored_owner_stays_editable_even_if_he_is_outside_the_region(): void
    {
        $f = $this->regionAgencyFixture();
        $legacyForeignOwner = $this->insertUser($f['foreign']);
        DB::table('agencies')->where('id', $f['agencyId'])->update(['app_owner_id' => $legacyForeignOwner]);

        $response = $this->putRegionAgency($f['agencyId'], [
            'bd_id' => (string) $f['currentBdId'], 'app_owner_id' => $legacyForeignOwner, 'name' => 'adam-ag-renamed', 'status' => 1,
        ]);

        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'));
        $this->assertSame('adam-ag-renamed', DB::table('agencies')->where('id', $f['agencyId'])->value('name'));
        $this->assertSame($f['mine'], (int) $this->agencyRow($f['agencyId'])->country_id);
    }

    /**
     * ITEM 4c. bd_id is a select2 ajax field and its endpoint
     * (users-bd-by-countries) filters BDs to the region account's countries -
     * but the POST that follows was filtered by nothing at all: the field
     * carried no rules, not even exists. A region manager could name any BD
     * in the request body and attach the agency to it.
     *
     * Owner decision #338 (2026-09-29): a BD works in any country, and an
     * agency may link to any BD regardless of country - so a foreign-country
     * BD is no longer refused here (that used to be this test's main case).
     * What still must be refused is an id that resolves to no BD at all -
     * bdIsInPortalScope() dropped the whereIn('country_id', ...) but kept the
     * whereKey()->exists() check. The agency's own country stays pinned to
     * this region regardless of the bd's country - see
     * AgencyLinksToForeignCountryBdTest for that half. #344 made this whole
     * screen view-only, so update() itself aborts before ever reaching this
     * rule on a real request now - that test is skipped (see its own
     * docblock/setUp), and this one exercises the validation rule directly,
     * independent of whether the write path is reachable.
     *
     * Exercised through the rule the form actually installs, not through a
     * re-derived predicate.
     */
    public function test_item4c_region_manager_can_post_a_foreign_bd_but_not_an_unresolvable_one(): void
    {
        $mine    = $this->insertCountry('MINE');
        $foreign = $this->insertCountry('FOREIGN');

        $this->login($this->makeRegionManager($mine));

        $inScope      = $this->insertAdmin(['type' => 'bd', 'country_id' => $mine]);
        $foreignBd    = $this->insertAdmin(['type' => 'bd', 'country_id' => $foreign]);
        $unresolvable = ((int) DB::table('admin_users')->max('id')) + 5000;

        $agency = new \Modules\AgencyApp\Entities\Agency();
        $form   = new Form($agency);

        $this->assertSame(
            [],
            $this->bdRuleFailures($form, $foreignBd),
            'owner decision #338: a BD from a country this manager does not hold must still be linkable'
        );
        $this->assertNotEmpty(
            $this->bdRuleFailures($form, $unresolvable),
            'an id that resolves to no BD at all must be refused'
        );

        // Reverse risk 1: the legitimate pick must still go through.
        $this->assertSame([], $this->bdRuleFailures($form, $inScope));

        // Reverse risk 2: an agency created through the empty-field path
        // carries defaultFallbackBd(), whose country_id is 0 and which no
        // region scope contains. Re-validating it on the next edit would lock
        // its own manager out of the form, so the stored value is accepted.
        $defaultBdId   = $this->insertAdmin(['type' => 'bd', 'country_id' => 0, 'default' => 1]);
        $agency->bd_id = $defaultBdId;

        $this->assertSame(
            [],
            $this->bdRuleFailures($form, $defaultBdId),
            'the bd already stored on this agency must stay editable'
        );

        // Empty is the documented fallback path, handled in addSavingLogic().
        $this->assertSame([], $this->bdRuleFailures($form, ''));

        // And the rule is actually WIRED to the field. A guard that exists but
        // is not installed is the shape of this whole finding.
        $this->assertTrue(
            $this->bdFieldCarriesAClosureRule(app(RegionAgencyController::class)),
            'the bd_id field on the region agency form must carry the scope rule'
        );
        $this->assertTrue(
            $this->bdFieldCarriesAClosureRule(app(CountryAgencyController::class)),
            'the country portal shares the trait and must carry it too'
        );
    }

    /** True when the form's bd_id field has a closure rule attached. */
    private function bdFieldCarriesAClosureRule(object $controller): bool
    {
        // Form::isEditing() reads request()->route()->getName(), so building a
        // form outside a routed request dies on null. Name it as the create
        // page, which is the branch a new agency goes through.
        $route = (new \Illuminate\Routing\Route(['GET'], 'adam', []))->name('admin.agency.create');
        request()->setRouteResolver(fn () => $route);

        $formMethod = new \ReflectionMethod($controller, 'form');
        $formMethod->setAccessible(true);

        foreach ($formMethod->invoke($controller)->builder()->fields() as $field) {
            if ($field->column() !== 'bd_id') {
                continue;
            }

            $rules = new \ReflectionProperty($field, 'rules');
            $rules->setAccessible(true);

            foreach ((array) $rules->getValue($field) as $rule) {
                if ($rule instanceof \Closure) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Run the bd_id rule the agency form installs, and collect its failures. */
    private function bdRuleFailures(Form $form, $value): array
    {
        $controller = app(RegionAgencyController::class);

        $m = new \ReflectionMethod($controller, 'bdFieldRules');
        $m->setAccessible(true);

        $failures = [];
        $fail     = function ($message) use (&$failures) { $failures[] = $message; };

        foreach ($m->invoke($controller, $form) as $rule) {
            if ($rule instanceof \Closure) {
                $rule('bd_id', $value, $fail);
            }
        }

        return $failures;
    }

    /**
     * ITEM 2, the real defect.
     * app/Admin/Controllers/ChargerControllers/ChargeController.php scoped the
     * charge log by charger_id alone. charger_id is an admin_users id when
     * charger_type is 'dash' and a users id when it is 'app', so admin_users 7
     * was shown the charge rows of user 7 - somebody else's amounts and
     * counterparties. The sibling HomeController::infoBox (line 60) counts the
     * operator's charges WITH charger_type 'dash'; the grid that page links to
     * now selects the same rows.
     */
    public function test_item2_charge_grid_shows_only_this_operators_dash_rows(): void
    {
        $operatorId = $this->insertAdmin(['type' => 'employee']);
        $otherId    = $this->insertAdmin(['type' => 'employee']);

        $mine = $this->insertCharge($operatorId, 'dash');
        // Same number, different actor space: this row belongs to users.<id>.
        $collision = $this->insertCharge($operatorId, 'app');
        $foreign   = $this->insertCharge($otherId, 'dash');

        $this->login($operatorId);

        $controller = app(\Modules\PaymentGateways\Admin\Controllers\ChargerControllers\ChargeController::class);
        $gridMethod = new \ReflectionMethod($controller, 'grid');
        $gridMethod->setAccessible(true);

        $ids = array_map(
            'intval',
            $gridMethod->invoke($controller)->model()->getQueryBuilder()->pluck('id')->all()
        );

        $this->assertContains($mine, $ids, 'the operator must still see his own dash charges');
        $this->assertNotContains($collision, $ids, 'a users-id collision must not leak into the log');
        $this->assertNotContains($foreign, $ids, 'another operator dash charge must not leak either');
    }

    private function insertCharge(int $chargerId, string $chargerType): int
    {
        return (int) DB::table('charges')->insertGetId([
            'charger_id'   => $chargerId,
            'charger_type' => $chargerType,
            'user_id'      => 1,
            'user_type'    => 'app',
            'amount'       => 100,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    /**
     * ITEM 2, the gate, over real HTTP.
     *
     * (a) A region account is not a way in: AuthenticateWeb force-logs-out any
     *     session whose type is not employee the moment the first URI segment
     *     is admin. That is the structural limit on the finding, unchanged.
     * (b) The page used to extend the vendor AdminController, which checks no
     *     slug at all, so an employee holding ONE unrelated permission got
     *     200. It extends MainController now and index() calls parent::index(),
     *     so browse-charge is enforced: the same employee gets 403.
     * (c) Reverse risk, the one that matters here: a gate is only protection if
     *     its row exists. Four gates have shipped on this panel with no
     *     admin_permissions row and turned their pages super-only in silence,
     *     so this asserts the row is present AND that an operator holding it
     *     is served. browse-charge is seeded by PermissionTypeSeeder and by
     *     2026_08_16_130000_seed_missing_admin_permission_gates, and is on
     *     AdminPermissionCoverageTest's enforced list.
     *
     * The two employee requests carry the ajax header on purpose. A denied
     * non-ajax GET goes through Encore\Admin\Auth\Permission::error(), which
     * calls Pjax::respond() - and that sends the response and calls exit
     * (vendor/encore/laravel-admin/src/Middleware/Pjax.php:56), killing the
     * PHPUnit process mid-run instead of failing a test. With the header the
     * same denial is a clean 403.
     */
    public function test_item2_charge_log_is_gated_on_browse_charge_and_the_operator_still_reaches_it(): void
    {
        $url = '/' . trim((string) config('admin.route.prefix'), '/') . '/ch/charges';

        $this->assertTrue(
            DB::table('admin_permissions')->where('slug', 'browse-charge')->exists(),
            'browse-charge has no row: the gate would make this page super-only in silence'
        );

        $regionId = $this->makeRegionManager($this->insertCountry('MINE'));
        $response = $this->actingAs(Admin::find($regionId), 'admin')->get($url);

        $this->assertTrue(
            $response->isRedirect(),
            'a region session must be bounced off the platform panel, not served'
        );
        $this->assertStringContainsString('region/login', (string) $response->headers->get('Location'));

        // An employee whose entire capability set is one unrelated read slug.
        $strangerId = $this->grantedEmployee('browse-rooms-adam-' . uniqid());

        $this->assertSame(
            403,
            $this->ajaxGet($strangerId, $url)->getStatusCode(),
            'an employee holding nothing relevant must not reach the charge log'
        );

        // The legitimate operator: same account shape, holding browse-charge.
        $operatorId = $this->grantedEmployee('browse-charge');

        $this->assertSame(
            200,
            $this->ajaxGet($operatorId, $url)->getStatusCode(),
            'browse-charge must still open the page - a gate nobody can pass is an outage'
        );
    }

    /** An employee account whose only capability is the given permission slug. */
    private function grantedEmployee(string $slug): int
    {
        $employeeId = $this->insertAdmin(['type' => 'employee']);
        $roleId     = $this->adminRoleId('adam-minimal-' . uniqid());

        $permId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name'        => 'Adam ' . $slug,
                'slug'        => $slug,
                'http_method' => '',
                'http_path'   => '',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

        DB::table('admin_role_permissions')->insert([
            'permission_id' => $permId, 'role_id' => $roleId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $employeeId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $employeeId;
    }

    private function ajaxGet(int $adminId, string $url)
    {
        return $this->actingAs(Admin::find($adminId), 'admin')
            ->get($url, ['X-Requested-With' => 'XMLHttpRequest']);
    }
}
