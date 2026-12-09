<?php

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-14 (plan 0.4): the administrator does not change a user's roles from the user's form. The shared users form shows them, read
 * only, and draws no type select; a posted type_user (the old select's name) changes nothing: users.type_user is a label written by
 * UserRoles::sync alone.
 */
final class UserFormRolesReadOnlyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
    }

    private function signIn(): void
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-roles-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA ROLES', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $pid = (int) DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** every enabled input and select the edit page drew, at the value it drew (what a browser posts) */
    private function payload(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $payload = [];
        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || in_array($name, ['_token', '_method'], true) || in_array($type, ['file', 'submit', 'button'], true) || $input->hasAttribute('disabled')) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }
            $payload[$name] = $input->getAttribute('value');
        }
        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }
            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }
            $payload[$select->getAttribute('name')] = $value;
        }

        return $payload;
    }

    public function test_the_form_shows_the_roles_and_a_posted_type_changes_nothing(): void
    {
        $this->signIn();
        $country = (int) (DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId(['name' => 'QA-ROLES', 'e_name' => 'QA-ROLES', 'created_at' => now(), 'updated_at' => now()]));
        // a phone of its own where the phone sign-in put the column (it is required on this form there)
        $user = \App\Models\User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'country_id' => $country]
            + (\App\Support\UserColumns::has('phone') ? ['phone' => '+2010' . random_int(10000000, 99999999)] : []));
        DB::table('users')->where('id', $user->id)->update(['type_user' => 3, 'agency_id' => 0, 'is_host' => 0]);
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert(['name' => 'QA-ROLES-CH-' . uniqid(), 'type' => 2, 'country_id' => 0, 'app_owner_id' => $user->id, 'coins' => 0, 'phone' => '1', 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $html = (string) $this->get("/admin/free-users/{$user->id}/edit")->assertOk()->getContent();
        $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, 'the edit page drew an exception');
        $this->assertStringNotContainsString('name="type_user"', $html, 'no type select');
        $this->assertStringContainsString(e(__('agencyapp::admin.role_charge_agency_owner')), $html, 'the roles are shown');

        $payload = $this->payload($html);
        $response = $this->put("/admin/free-users/{$user->id}", ['type_user' => 5] + $payload + ['_token' => csrf_token(), '_method' => 'PUT']);

        $this->assertNotSame(500, $response->getStatusCode());
        $this->assertSame(3, (int) DB::table('users')->where('id', $user->id)->value('type_user'), 'a posted type_user is not written');
    }
}
