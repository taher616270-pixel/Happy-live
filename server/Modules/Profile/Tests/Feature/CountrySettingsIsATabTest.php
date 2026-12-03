<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The country settings are the Country tab of Account Settings (a slot of the profile), not a page of the Users menu: the old path redirects to
 * the tab, the tab draws the form with the current mode, and saving comes back to the tab.
 */
final class CountrySettingsIsATabTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function superAdmin(): \App\Models\Admin
    {
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'cs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'cs', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('cs-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', '*')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

        return \App\Models\Admin::find($adminId);
    }

    public function test_the_profile_registers_the_country_tab_with_its_permission(): void
    {
        $tab = PanelSlots::all('account_settings.tab')['country'] ?? null;

        $this->assertNotNull($tab);
        $this->assertSame('profile::country.countryMode', $tab['view']);
        $this->assertSame('profile.browse-country-settings', $tab['permission']);
        $menu = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true)['slots']['panel_menu'] ?? [];
        $uris = collect($menu)->flatMap(fn ($section) => collect($section['children'] ?? [])->pluck('uri'))->all();
        $this->assertNotContains('profile/country-settings', $uris, 'the Users menu no longer lists the country settings');
    }

    public function test_the_old_path_redirects_to_the_tab_and_the_tab_draws_the_form(): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')->get('/admin/profile/country-settings')->assertRedirect(admin_url('account-settings?tab=country'));

        $this->actingAs($admin, 'admin')->get('/admin/account-settings?tab=country')->assertOk()
            ->assertSee('name="country_mode"', false)
            ->assertSee(admin_url('profile/country-settings'), false);

        $this->actingAs($admin, 'admin')->post('/admin/profile/country-settings', ['country_mode' => 'auto'])->assertRedirect(admin_url('account-settings?tab=country'));
        $this->assertSame('auto', \Modules\Profile\PersonalData\Services\CountryMode::current());
    }

    private function saveFromTheTab(string $optional): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
        $this->actingAs($this->superAdmin(), 'admin')
            ->post('/admin/profile/country-settings', ['country_mode' => 'user', 'country_optional' => $optional])
            ->assertRedirect(admin_url('account-settings?tab=country'));
    }

    public function test_saving_the_tab_with_the_country_optional_lets_a_person_without_one_through(): void
    {
        $user = \App\Models\User::factory()->create(['country_id' => null]);

        $this->saveFromTheTab('1');

        $this->assertTrue(\Modules\Profile\PersonalData\Services\CountryMode::optional());
        $this->assertNotContains('country', \Modules\Profile\PersonalData\Services\FirstInfoMissing::of($user->fresh()), 'optional: the country is not asked for');
    }

    public function test_saving_the_tab_with_the_country_required_asks_a_person_without_one(): void
    {
        $user = \App\Models\User::factory()->create(['country_id' => null]);
        $this->saveFromTheTab('1');

        $this->saveFromTheTab('0');

        $this->assertFalse(\Modules\Profile\PersonalData\Services\CountryMode::optional());
        $this->assertContains('country', \Modules\Profile\PersonalData\Services\FirstInfoMissing::of($user->fresh()), 'required: the country is asked for');
    }
}
