<?php

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\UserFormFields;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Form;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The real admin page /admin/users/{id}/edit, over HTTP: the bio is always on it (profile), and every field another feature puts on the
 * users form (date of birth, country, UID) is on the page when that feature is installed and absent when it is not. A server with the
 * profile alone must open this page without the fields of features it does not have.
 */
class AdminUserEditFormHttpTest extends RegressionTestCase
{
    /** what the page must print for each form column (the input name the form gives it) */
    private const INPUT = [
        'bio' => 'name="bio"',
        'profile.birthday' => 'name="profile[birthday]"',
        'country_id' => 'name="country_id"',
        'uid' => 'name="uid"',
    ];

    private function columns(): array
    {
        $form = new Form(new User());
        app(UserFormFields::class)->apply($form, 'users');

        return $form->builder()->fields()->map(fn ($field) => $field->column())->all();
    }

    private function loginAsAdministrator(): void
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-form-admin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-FORM-ADMIN',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    public function test_the_edit_page_prints_every_field_the_installed_features_put_on_the_form(): void
    {
        $user = User::factory()->create(['bio' => 'a bio from the test']);
        $this->loginAsAdministrator();
        $columns = $this->columns();

        $this->assertContains('bio', $columns, 'the profile always puts the bio on the users form');

        $html = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/admin/users/{$user->id}/edit")->assertStatus(200)->getContent();

        $this->assertStringContainsString('a bio from the test', $html);
        foreach (self::INPUT as $column => $input) {
            if (in_array($column, $columns, true)) {
                $this->assertStringContainsString($input, $html, "the form has {$column} but the page does not print it");
            } else {
                $this->assertStringNotContainsString($input, $html, "the page prints {$column} although no installed feature put it on the form");
            }
        }
    }
}
