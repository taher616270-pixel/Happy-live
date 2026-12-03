<?php

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The users list and forms show the country only through the places "user country" fills: the base screens draw none of it. */
class CountryPanelPlacesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function signIn(): void
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-ucp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
    }

    public function test_the_base_screens_draw_no_country_filter_field_or_column_themselves(): void
    {
        foreach (['app/Admin/Controllers/UserController.php', 'Modules/AgencyApp/Http/Controllers/Admin/Concerns/SharedUserListScreen.php'] as $file) {
            $code = (string) file_get_contents(base_path($file));
            $this->assertStringNotContainsString('countrySelect', $code, $file);
            $this->assertStringNotContainsString("__('Country')", $code, $file);
            $this->assertStringNotContainsString("'country_id' => ['nullable'", $code, $file);
        }
    }

    public function test_the_add_on_fills_the_filter_and_the_form_field(): void
    {
        $this->assertNotNull(PanelSlots::get('users.filter', 'country'));
        $this->assertSame(['users', 'shared-users'], PanelSlots::get('users.form_field', 'country')['screens']);

    }

    public function test_the_flag_beside_the_name_is_the_add_ons_and_a_base_without_it_prints_none(): void
    {
        $this->signIn();
        $countryId = (int) DB::table('countries')->insertGetId(['name' => 'QA-FLAG', 'e_name' => 'QA-FLAG-EN', 'iso' => 'QZ', 'flag' => 'images/flags/qz.svg', 'created_at' => now(), 'updated_at' => now()]);
        $user = User::factory()->create(['country_id' => $countryId]);

        $withAddOn = app(\App\Admin\Presenters\UserPresenter::class)->adminUserCard($user);
        $this->assertStringContainsString('auc-flag', $withAddOn);
        $this->assertStringContainsString('qz.svg', $withAddOn);

        $entry = PanelSlots::get('user.card_marker', 'country');
        PanelSlots::forget('user.card_marker', 'country');
        try {
            $without = app(\App\Admin\Presenters\UserPresenter::class)->adminUserCard($user);
            $this->assertStringNotContainsString('auc-flag', $without, 'a base without the add-on prints no flag');
            $this->assertStringContainsString('auc-name', $without);
        } finally {
            PanelSlots::register('user.card_marker', 'country', 'profile', $entry);
        }
    }

    public function test_the_pages_show_them_with_the_add_on_installed(): void
    {
        $this->signIn();
        $user = User::factory()->create();

        $list = $this->get('/admin/users')->assertOk()->getContent();
        $this->assertStringContainsString('name="country_id"', $list, 'the filter');
        $this->assertStringContainsString(__('Country'), $list, 'the filter / column label');

        $edit = $this->get('/admin/users/' . $user->id . '/edit')->assertOk()->getContent();
        $this->assertStringContainsString('name="country_id"', $edit, 'the form field');
    }
}
