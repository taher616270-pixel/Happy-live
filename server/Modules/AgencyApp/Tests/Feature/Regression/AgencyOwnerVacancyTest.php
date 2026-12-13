<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController;
use Modules\AgencyApp\Transformers\Api\V1\AgencyDetailsResource;
use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Services\Domain\AgencyService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regression guards for the 2026-09-01 owner-vacancy fix.
 *
 * Root cause: uq_agencies_app_owner_id_type is a UNIQUE(app_owner_id, type)
 * index that has no concept of soft-delete. A soft-deleted agency still held
 * its old app_owner_id, permanently blocking that user from ever owning
 * another agency of the same type. The fix: agencies are never deleted
 * (DeleteAgencyAction removed everywhere); a departed owner leaves
 * app_owner_id = NULL (never 0 — 0 is a real, colliding value under the
 * UNIQUE index, only NULL is allowed to repeat), and the admin panel can
 * assign a new owner to an ownerless agency in place.
 *
 * These tests drive the REAL Modules\AgencyApp\Http\Controllers\Admin\AgencyController::update()
 * path (the hardened transfer flow: locked transaction, duplicate-owner
 * pre-check with a named message, 1062 fallback) exactly as the browser
 * form would, rather than re-implementing its logic.
 */
class AgencyOwnerVacancyTest extends AgencyRegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'users_joined_agencies'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeBd(array $overrides = []): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email'   => 'qa-agy-bd-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AGY-BD',
            'type'       => 'bd',
            'di'         => 0,
            'default'    => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /** Encore-admin 'administrator' account (bypasses Permission::check). */
    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-agy-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-AGY-ADMIN', 'type' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    /**
     * Submits the admin "edit agency" form exactly like a browser PUT would,
     * through the real, hardened controller path.
     */
    private function submitAgencyForm(int $agencyId, array $input, User $actingUser): mixed
    {
        // addSavingLogic() reads Auth::id() (default 'web' guard) for
        // kicked_by_admin bookkeeping; MainController::update() gates on
        // Permission::check(), which needs the encore-admin 'admin' guard.
        Auth::login($actingUser);
        $this->loginAsAdministrator();

        $request = Request::create('/admin/agencies/' . $agencyId, 'PUT', $input);
        // Form::isEditing() reads request()->route()->getName(); bind the
        // real matching route (admin.agencies.update) instead of going
        // through the HTTP kernel.
        $request->setRouteResolver(fn() => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        return app(AgencyController::class)->update($agencyId);
    }

    private function sessionErrorsFor(mixed $response, string $field): ?string
    {
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $bag = $response->getSession()?->get('errors');
        $this->assertNotNull($bag, 'Expected the rejected save to flash an errors MessageBag into the session.');

        return $bag->first($field) ?: null;
    }

    public function test_former_owner_can_own_a_new_agency_after_old_one_is_restored_ownerless(): void
    {
        $formerOwner = $this->makeUser();
        $bd = $this->makeBd(['default' => 1]);

        // Post-fix state (exactly what the 2026_09_01 migration produces):
        // the old agency exists (not soft-deleted) but its owner seat is
        // empty, never a lingering app_owner_id.
        $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-old-' . uniqid(),
        ]);

        $newAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-new-' . uniqid(),
        ]);

        $admin = $this->makeUser();

        $response = $this->submitAgencyForm($newAgencyId, [
            'app_owner_id' => $formerOwner->id,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-new-updated',
            'status'       => 1,
        ], $admin);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull(
            $response->getSession()?->get('errors'),
            'Assigning the former owner to a different agency of the same type must not hit the UNIQUE(app_owner_id, type) index.'
        );

        $this->assertSame((int) $formerOwner->id, (int) DB::table('agencies')->where('id', $newAgencyId)->value('app_owner_id'));
    }

    public function test_multiple_ownerless_agencies_of_the_same_type_coexist(): void
    {
        $bd = $this->makeBd();

        $first = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);
        $second = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);
        $third = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);

        $this->assertNotSame($first, $second);
        $this->assertNotSame($second, $third);
        $this->assertSame(3, DB::table('agencies')->whereIn('id', [$first, $second, $third])->whereNull('app_owner_id')->where('type', 1)->count());
    }

    public function test_assigning_owner_to_ownerless_agency_sets_user_agency_id_and_type(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-vacant-' . uniqid(),
        ]);

        $newOwner = $this->makeUser();
        $admin = $this->makeUser();

        $response = $this->submitAgencyForm($agencyId, [
            'app_owner_id' => $newOwner->id,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-vacant-updated',
            'status'       => 1,
        ], $admin);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($response->getSession()?->get('errors'), 'Assigning an owner to a vacant seat must succeed.');

        $agencyRow = DB::table('agencies')->where('id', $agencyId)->first();
        $this->assertSame((int) $newOwner->id, (int) $agencyRow->app_owner_id);

        $userRow = DB::table('users')->where('id', $newOwner->id)->first(['agency_id', 'type_user']);
        $this->assertSame($agencyId, (int) $userRow->agency_id);
        $this->assertSame(2, (int) $userRow->type_user);

        $this->assertTrue(
            DB::table('users_joined_agencies')
                ->where(['user_id' => $newOwner->id, 'agency_id' => $agencyId, 'type' => 1])
                ->whereNull('leave_date')
                ->exists(),
            'A UsersJoinedAgency ownership row must be created for the new owner.'
        );
    }

    public function test_assigning_an_owner_who_already_owns_an_agency_is_rejected_with_the_real_agency_name(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $busyOwner = $this->makeUser();

        $existingAgencyName = 'QA-AG-existing-' . uniqid();
        $this->insertAgency([
            'app_owner_id' => $busyOwner->id,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => $existingAgencyName,
        ]);

        $vacantAgencyId = $this->insertAgency([
            'app_owner_id' => null,
            'type'         => 1,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-vacant-' . uniqid(),
        ]);

        $admin = $this->makeUser();

        $response = $this->submitAgencyForm($vacantAgencyId, [
            'app_owner_id' => $busyOwner->id,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-vacant-updated',
            'status'       => 1,
        ], $admin);

        $message = $this->sessionErrorsFor($response, 'app_owner_id');

        $this->assertNotNull($message);
        $this->assertStringContainsString($existingAgencyName, $message, 'The rejection message must name the real agency, not a generic "another agency" message.');
        $this->assertNull(DB::table('agencies')->where('id', $vacantAgencyId)->value('app_owner_id'), 'The vacant agency must remain ownerless after a rejected assignment.');
    }

    /**
     * Owner 11-14: a host in another agency cannot own an agency. The form moved him out of his agency into this one (kick, then agency_id);
     * now it is refused with the rule's words, and nothing moves: he stays a host where he was, the seat stays vacant.
     */
    public function test_assigning_an_owner_who_is_a_host_in_another_agency_is_refused_and_moves_nobody(): void
    {
        $bd = $this->makeBd(['default' => 1]);
        $otherAgency = $this->insertAgency(['app_owner_id' => $this->makeUser()->id, 'type' => 1, 'bd_id' => $bd, 'name' => 'QA-AG-other-' . uniqid()]);
        $host = $this->makeUser();
        DB::table('users')->where('id', $host->id)->update(['agency_id' => $otherAgency, 'is_host' => 1, 'type_user' => 1]);
        $vacantAgencyId = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd, 'name' => 'QA-AG-vacant-' . uniqid()]);

        $response = $this->submitAgencyForm($vacantAgencyId, [
            'app_owner_id' => $host->id,
            'bd_id'        => $bd,
            'name'         => 'QA-AG-vacant-updated',
            'status'       => 1,
        ], $this->makeUser());

        $this->assertSame(__('agencyapp::api.host_in_another_agency_cannot_own'), $this->sessionErrorsFor($response, 'app_owner_id'));
        $this->assertNull(DB::table('agencies')->where('id', $vacantAgencyId)->value('app_owner_id'), 'the seat stays vacant');
        $this->assertSame([$otherAgency, 1], array_map('intval', array_values((array) DB::table('users')->where('id', $host->id)->first(['agency_id', 'type_user']))), 'he stays a host where he was');
    }

    public function test_join_agency_guard_checks_the_agency_still_exists_not_just_a_stale_agency_id(): void
    {
        $formerOwner = $this->makeUser();
        $bd = $this->makeBd();

        // Simulate the historical bug's leftover state directly: the user's
        // agency_id still points at an agency id, matching production rows
        // where the FK was never cleared. AgencyService::joinAgency() must
        // check whether that agency actually still exists rather than
        // trusting the stale, non-zero foreign key.
        $goneAgencyId = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);
        DB::table('agencies')->where('id', $goneAgencyId)->delete(); // hard-delete: id no longer exists at all
        DB::table('users')->where('id', $formerOwner->id)->update(['agency_id' => $goneAgencyId]);

        $targetAgencyId = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd, 'status' => 1]);

        $service = app(AgencyService::class);
        $request = Request::create('/agency/join', 'POST', ['agency_id' => $targetAgencyId, 'whatsapp' => '+10000000']);

        $formerOwner->refresh();
        $service->joinAgency($formerOwner, $request);

        $this->assertTrue(
            DB::table('agency_join_requests')->where(['user_id' => $formerOwner->id, 'agency_id' => $targetAgencyId])->exists(),
            'A user whose agency_id points at an agency that no longer exists must be able to request joining a different one.'
        );
    }

    public function test_ownerless_agency_does_not_break_agency_details_resource(): void
    {
        $bd = $this->makeBd();
        $agencyId = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);

        $agency = Agency::query()->with('owner')->findOrFail($agencyId);

        $requester = $this->makeUser();
        $request = Request::create('/agency/details', 'GET');
        $request->setUserResolver(fn() => $requester);

        $resource = (new AgencyDetailsResource($agency))->toArray($request);

        $this->assertIsArray($resource['owner'], 'An ownerless agency must render a placeholder owner array instead of crashing MyDataForAgencyResource on a null model.');
        $this->assertSame(0, $resource['owner']['id']);
    }

    public function test_migration_restores_soft_deleted_agencies_and_vacates_owner_without_touching_members(): void
    {
        $migration = require base_path('Modules/AgencyApp/Database/Migrations/2026_09_01_000000_restore_soft_deleted_agencies_and_vacate_owner.php');

        $bd = $this->makeBd();
        $owner = $this->makeUser();
        $member = $this->makeUser();

        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 1,
            'bd_id'        => $bd,
        ]);

        // Member moved on to a different agency after being kicked at
        // delete-time — this must NOT be reverted by the migration.
        $otherAgencyId = $this->insertAgency(['app_owner_id' => null, 'type' => 1, 'bd_id' => $bd]);
        DB::table('users')->where('id', $member->id)->update(['agency_id' => $otherAgencyId]);

        DB::table('agencies')->where('id', $agencyId)->update(['deleted_at' => now()]);

        $migration->up();

        $restored = DB::table('agencies')->where('id', $agencyId)->first();
        $this->assertNull($restored->deleted_at, 'The agency must no longer be soft-deleted.');
        $this->assertNull($restored->app_owner_id, 'The restored agency must be ownerless (NULL, not 0).');

        $this->assertSame(
            $otherAgencyId,
            (int) DB::table('users')->where('id', $member->id)->value('agency_id'),
            'A member who has since moved to a different agency must not be pulled back into the restored one.'
        );
    }
}
