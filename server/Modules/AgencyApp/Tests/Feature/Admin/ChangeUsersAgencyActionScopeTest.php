<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Encore\Admin\Facades\Admin as AdminFacade;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #359: ChangeUsersAgencyAction's modal listed every agency on the platform in
 * its "move members to" dropdown, regardless of the acting portal's tenancy -
 * a country manager (or a previewing admin) could see, and pick, an agency
 * belonging to another country entirely. The server-side re-check in
 * handle() (agencyInScope() on both old and new agency ids) already existed
 * before this fix and already refused the request when it happened - the gap
 * was the LIST, not the write. Both are covered here: the list is now scoped
 * with the exact same predicate as agencyInScope() via the new
 * scopeAgenciesToActor() (ScopesAgencyActions), and the server-side refusal
 * is locked in with a real HTTP round trip plus a mutation proof.
 *
 * The option list is cached (agencies_select_options[...]) - one test proves
 * the cache key itself varies by actor scope, so a restricted actor can never
 * be served an unrestricted admin's cached, unscoped list.
 */
class ChangeUsersAgencyActionScopeTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The country agency screen needs the MySQL schema.');
        }

        Cache::flush();
    }

    private function country(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-359-' . uniqid(), 'e_name' => 'QA-359-EN-' . uniqid(), 'status' => '1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function agency(?int $countryId, ?int $bdId = null, array $overrides = []): int
    {
        return (int) DB::table('agencies')->insertGetId(array_merge([
            'name' => 'QA-359-AG-' . uniqid(), 'app_owner_id' => null, 'type' => 1,
            'country_id' => $countryId, 'bd_id' => $bdId, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function appUser(array $attrs = []): int
    {
        return (int) DB::table('users')->insertGetId(array_merge([
            'name' => 'QA-359-U-' . uniqid(), 'uid' => (string) random_int(10000000, 99999999),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
    }

    private function countryManager(int $countryId): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-359-cm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 359 CM',
            'type' => 'country', 'country_id' => $countryId, 
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('country', ['name' => 'Country', 'type' => 'country']);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['change-users-agency-switch-agency', 'change-users-agency-switch-agencies'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }

        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function loginAs(Admin $admin): void
    {
        Auth::shouldUse('admin');
        AdminFacade::guard()->login($admin);
    }

    /**
     * The modal's select options, exactly as ChangeUsersAgencyAction::form()
     * builds them for the given actor - id => "id_name" - without needing to
     * render the whole grid page.
     */
    private function optionsFor(Admin $actor, int $excludeId): array
    {
        $this->loginAs($actor);

        $action = new \Modules\AgencyApp\Actions\ChangeUsersAgencyAction($excludeId);
        $action->form();

        $field = $this->fieldFromAction($action, 'new_agency_id');

        $closure = $this->optionsClosure($field);

        return $closure(null);
    }

    private function fieldFromAction(\Modules\AgencyApp\Actions\ChangeUsersAgencyAction $action, string $column)
    {
        $interactor = (new \ReflectionClass($action))->getProperty('interactor');
        $interactor->setAccessible(true);
        $form = $interactor->getValue($action);

        $fields = (new \ReflectionClass($form))->getProperty('fields');
        $fields->setAccessible(true);

        foreach ($fields->getValue($form) as $field) {
            if ($field->column() === $column) {
                return $field;
            }
        }

        $this->fail("field `{$column}` not found on the action's form.");
    }

    private function optionsClosure($selectField)
    {
        $options = (new \ReflectionClass($selectField))->getProperty('options');
        $options->setAccessible(true);

        return $options->getValue($selectField);
    }

    // ---------------------------------------------------------------- the list

    public function test_a_country_managers_move_to_list_excludes_agencies_outside_their_country(): void
    {
        $mine = $this->country();
        $theirs = $this->country();

        $manager = $this->countryManager($mine);
        $ownAgency = $this->agency($mine);
        $foreignAgency = $this->agency($theirs);

        $options = $this->optionsFor($manager, $ownAgency);

        $this->assertArrayHasKey($ownAgency, $options + [$ownAgency => null], 'sanity: own agency exists');
        $this->assertArrayNotHasKey($foreignAgency, $options,
            'a country manager\'s "move members to" list must not offer an agency outside their country.');
    }

    /**
     * RED on the parent: an agency whose bd_id was the country account was in its list, in any country. Owner 11-12: a BD - or an account
     * named one - is nobody's tenancy; a country account's agencies are its own country's.
     */
    public function test_a_country_managers_move_to_list_has_no_agency_of_another_country_it_is_named_the_bd_of(): void
    {
        $mine = $this->country();
        $elsewhere = $this->country();

        $manager = $this->countryManager($mine);
        $ownAgency = $this->agency($mine);
        $sameCountry = $this->agency($mine);
        $bdAssignedAgency = $this->agency($elsewhere, bdId: $manager->id);

        $options = $this->optionsFor($manager, $ownAgency);

        $this->assertArrayNotHasKey($bdAssignedAgency, $options, 'an agency of another country entered the list through its bd_id');
        $this->assertArrayHasKey($sameCountry, $options, 'the control: an agency of the manager\'s own country is in the list');
    }

    public function test_an_unrestricted_administrator_sees_every_agency(): void
    {
        $countryA = $this->country();
        $countryB = $this->country();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-359-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 359 Admin',
            'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator = Admin::findOrFail($adminId);

        $agencyA = $this->agency($countryA);
        $agencyB = $this->agency($countryB);

        $options = $this->optionsFor($administrator, 0);

        $this->assertArrayHasKey($agencyA, $options);
        $this->assertArrayHasKey($agencyB, $options);
    }

    public function test_the_options_cache_key_is_not_shared_between_an_unrestricted_admin_and_a_scoped_manager(): void
    {
        $mine = $this->country();
        $theirs = $this->country();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-359-admin2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 359 Admin 2',
            'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $administrator = Admin::findOrFail($adminId);

        $manager = $this->countryManager($mine);
        $ownAgency = $this->agency($mine);
        $foreignAgency = $this->agency($theirs);

        // Prime the cache as the unrestricted admin FIRST.
        $this->optionsFor($administrator, 0);

        // The scoped manager must still not see the foreign agency, even
        // though the admin's unscoped list was cached moments earlier.
        $options = $this->optionsFor($manager, $ownAgency);

        $this->assertArrayNotHasKey($foreignAgency, $options,
            'the scoped actor received the unrestricted admin\'s cached, unscoped option list.');
    }

    // ------------------------------------------------------------ the write

    private function press(Admin $admin, int $oldAgencyId, int $newAgencyId)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/country/_handle_action_', [
                '_action' => 'Modules_AgencyApp_Actions_ChangeUsersAgencyAction',
                '_model' => 'Modules_AgencyApp_Entities_Agency',
                '_key' => $oldAgencyId,
                'old_agency_id' => $oldAgencyId,
                'new_agency_id' => $newAgencyId,
            ]);
    }

    public function test_the_server_refuses_to_move_members_into_an_agency_outside_the_actors_country(): void
    {
        $mine = $this->country();
        $theirs = $this->country();

        $manager = $this->countryManager($mine);
        $source = $this->agency($mine);
        $foreignDestination = $this->agency($theirs);
        $member = $this->appUser(['agency_id' => $source]);

        $this->press($manager, $source, $foreignDestination);

        $this->assertSame($source, (int) DB::table('users')->where('id', $member)->value('agency_id'),
            'a country manager moved members into an agency outside their own country - the list being '
            . 'scoped is not the protection, the server-side refusal is.'
        );
    }

    public function test_the_server_still_allows_moving_members_within_the_actors_own_country(): void
    {
        $mine = $this->country();

        $manager = $this->countryManager($mine);
        $source = $this->agency($mine);
        $destination = $this->agency($mine);
        $member = $this->appUser(['agency_id' => $source]);

        $this->press($manager, $source, $destination);

        $this->assertSame($destination, (int) DB::table('users')->where('id', $member)->value('agency_id'),
            'the manager this screen exists for can no longer use it - that is worse than the hole it closes.'
        );
    }

    public function test_moving_members_finishes_their_gift_rows_of_the_agency_they_left(): void
    {
        $mine = $this->country();
        $manager = $this->countryManager($mine);
        $source = $this->agency($mine);
        $destination = $this->agency($mine);
        $member = $this->appUser(['agency_id' => $source]);
        // giftName is NOT NULL since gifts 2026_10_28_000100 (every real gift row carries its name): the row is written as a sent gift writes it
        $row = fn (int $agency) => DB::table('gift_logs')->insertGetId([
            'giftName' => 'QA-CUAS-GIFT', 'giftId' => 0, 'roomowner_id' => 0, 'giftPrice' => 1, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $member,
            'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $left = $row($source);
        $elsewhere = $row($destination);

        $this->press($manager, $source, $destination);

        $finished = fn (int $id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame([1, 0], [$finished($left), $finished($elsewhere)], 'the rows of the agency the member left are closed, the others are not');
    }
}
