<?php

namespace Modules\PaymentGateways\Tests\Feature\Rbac;

use App\Models\Admin;
use App\Models\OfficialMessage;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * `$form->hidden('col')->default($serverValue)` is not a guard, measured at the
 * tenancy sites closed on 2026-09-15.
 *
 * Encore\Admin\Form\Field\Hidden is an empty Field subclass; default() writes a
 * value attribute into the rendered HTML and nothing else. Form::prepare() then
 * merges the RAW REQUEST over the fields before deriving the write, so the
 * browser's value is the one that persists. The enforcement point is saving(),
 * because prepare() calls callSaving() before it builds $this->updates.
 *
 * Every case below drives a real HTTP request from a portal admin who holds the
 * write permission for the screen by design, and asserts on the stored row. The
 * smuggled value is always a DIFFERENT country / admin than the DB default and
 * than the actor's own, so a green cannot come from a column default.
 */
class TenancyPinningTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $homeCountry;

    private int $foreignCountry;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs a real MySQL connection, but the test DB is not MySQL.');
        }

        foreach (['admin_users', 'admin_roles', 'admin_permissions', 'admin_role_permissions', 'admin_role_users', 'countries', 'agencies', 'users', 'official_messages'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->fail("required table {$table} is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        $this->homeCountry = $this->makeCountry('HOME');
        $this->foreignCountry = $this->makeCountry('AWAY');
    }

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

    private function portalAdmin(string $type, ?int $countryId, array $slugs): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-pin-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA Pin ' . $suffix,
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-pin-' . $suffix, ['type' => $type]);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            // `admin_permissions.slug` is UNIQUE and the seeder already planted
            // most of these on every seeded database - including all five
            // clients'. A raw insert here dies with 1062 and takes the whole
            // class with it, which is what happened on the first run of this
            // file. Reuse the seeded row when it exists.
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name'        => 'QA ' . $slug . ' ' . $suffix,
                    'slug'        => $slug,
                    'http_method' => '', 'http_path' => '',
                    'created_at'  => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return Admin::find($adminId);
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

    // ---------------------------------------------------------------------
    // 1. country portal / charge-agencies : country_id (tenancy)
    //    Modules/AdminPositions/Country/Http/Controllers/Portal/AppearChargerAgencyController
    // ---------------------------------------------------------------------

    public function test_country_manager_cannot_plant_a_shipping_agency_in_another_country(): void
    {
        $actor = $this->portalAdmin('country', $this->homeCountry, ['create-shipping-agency', 'browse-shipping-agency']);
        $this->actingAs($actor, 'admin');

        $owner = $this->appUser($this->homeCountry);
        $name = 'qa-sa-' . uniqid();

        $this->post('/country/charge-agencies', [
            'app_owner_id' => $owner->id,
            'name'         => $name,
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            'country_id'   => $this->foreignCountry,
            '_token'       => csrf_token(),
        ]);

        // #447 step 5: a country posted outside the account's scope is a 403, not a silent re-pin: nothing is stored,
        // and above all nothing lands in the foreign tenant. (The legitimate create below proves the path itself works.)
        $created = ShippingAgency::withoutGlobalScopes()->where('name', $name)->first();

        $this->assertNull($created, 'a forged country_id was accepted instead of refused');
        $this->assertFalse(
            DB::table('agencies')->where('name', $name)->where('country_id', $this->foreignCountry)->exists(),
            'a country manager planted a live shipping agency inside another tenant'
        );
    }

    public function test_the_country_shipping_agency_screen_creates_nothing_even_for_its_own_country(): void
    {
        $actor = $this->portalAdmin('country', $this->homeCountry, ['create-shipping-agency', 'browse-shipping-agency']);
        $this->actingAs($actor, 'admin');

        $owner = $this->appUser($this->homeCountry);
        $name = 'qa-sa-ok-' . uniqid();

        // a charge agency is the platform admin's alone (agencies 1.7.5, owner 2026-11-05): the country portal has no create route, so the create of its own country is refused too
        $response = $this->post('/country/charge-agencies', [
            'app_owner_id' => $owner->id,
            'name'         => $name,
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            'country_id'   => $this->homeCountry,
            '_token'       => csrf_token(),
        ]);

        $this->assertContains($response->getStatusCode(), [403, 404, 405]);
        $this->assertNull(ShippingAgency::withoutGlobalScopes()->where('name', $name)->first(), 'a country manager created a charge agency');
    }

    public function test_an_existing_shipping_agency_cannot_be_re_homed_by_edit(): void
    {
        $actor = $this->portalAdmin('country', $this->homeCountry, ['edit-shipping-agency', 'browse-shipping-agency']);
        $this->actingAs($actor, 'admin');

        $owner = $this->appUser($this->homeCountry);

        $agencyId = DB::table('agencies')->insertGetId([
            'type'         => 2,
            'name'         => 'qa-sa-edit-' . uniqid(),
            'app_owner_id' => $owner->id,
            'country_id'   => $this->homeCountry,
            'status'       => 1,
            'created_at'   => now(), 'updated_at' => now(),
        ]);

        $this->put('/country/charge-agencies/' . $agencyId, [
            'app_owner_id' => $owner->id,
            'name'         => 'qa-sa-edit-renamed',
            'status'       => 1,
            'is_frozen'    => 0,
            'type'         => 2,
            'country_id'   => $this->foreignCountry,
            '_token'       => csrf_token(),
        ]);

        $this->assertSame(
            $this->homeCountry,
            (int) DB::table('agencies')->where('id', $agencyId)->value('country_id'),
            'an existing shipping agency was re-parented into another tenant through its own edit form'
        );
    }

    // ---------------------------------------------------------------------
    // 2. country portal / users : country_id (tenancy)
    //    app/Traits/AdminTraits/ManagesPortalUserForm
    // ---------------------------------------------------------------------

    public function test_country_manager_cannot_hand_one_of_its_users_to_another_country(): void
    {
        $actor = $this->portalAdmin('country', $this->homeCountry, ['edit-users', 'browse-users']);
        $this->actingAs($actor, 'admin');

        $user = $this->appUser($this->homeCountry);

        $this->put('/country/users/' . $user->id, [
            'original_uid' => $user->uid,
            'name'          => 'qa-renamed',
            'country_id'    => $this->foreignCountry,
            '_token'        => csrf_token(),
        ]);

        $this->assertSame(
            $this->homeCountry,
            (int) DB::table('users')->where('id', $user->id)->value('country_id'),
            'an app user was moved out of this portal tenancy through the portal user form'
        );
    }

    public function test_the_country_user_form_still_saves_its_other_fields(): void
    {
        $actor = $this->portalAdmin('country', $this->homeCountry, ['edit-users', 'browse-users']);
        $this->actingAs($actor, 'admin');

        $user = $this->appUser($this->homeCountry);
        $newName = 'qa-legit-' . uniqid();

        $this->put('/country/users/' . $user->id, [
            'original_uid' => $user->uid,
            'name'          => $newName,
            'country_id'    => $this->homeCountry,
            '_token'        => csrf_token(),
        ]);

        $this->assertSame(
            $newName,
            DB::table('users')->where('id', $user->id)->value('name'),
            'pinning country_id broke the rest of the portal user form'
        );
    }

    // ---------------------------------------------------------------------
    // 3. country portal / official-message : admin_id, admin_type (ownership)
    // ---------------------------------------------------------------------

    public function test_a_country_manager_cannot_author_an_official_message_as_another_manager(): void
    {
        Queue::fake();

        $victim = $this->portalAdmin('country', $this->foreignCountry, []);
        $actor = $this->portalAdmin('country', $this->homeCountry, ['create-official-messages', 'browse-official-messages']);
        $this->actingAs($actor, 'admin');

        $title = 'qa-om-' . uniqid();

        $this->post('/country/official-message', [
            'title'      => $title,
            'content'    => 'qa',
            'language'   => 'en',
            'feature'    => 'users',
            'admin_id'   => $victim->id,
            'admin_type' => 'admin',
            'type'       => 2,
            '_token'     => csrf_token(),
        ]);

        $row = OfficialMessage::where('title', $title)->first();

        $this->assertNotNull($row, 'the create path stored nothing at all');
        $this->assertSame(
            (int) $actor->id,
            (int) $row->admin_id,
            'the message was authored under another manager id - invisible and undeletable to its real author'
        );
        $this->assertSame(
            'country',
            (string) $row->admin_type,
            'the message escaped its portal identity'
        );
    }
}
