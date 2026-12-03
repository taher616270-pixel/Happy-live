<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Support\DefaultCover;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * "Default cover photo": a tab of Account Settings (Profile) where the admin uploads the cover a person without cover photos is shown. The app
 * reads its link with `/config/settings`, so a new one reaches the app without an update; resetting goes back to the picture the feature ships
 * (none shipped: an empty link, and the app draws its own).
 */
final class DefaultCoverSettingTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function admin(): Admin
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'profile'], ['name' => 'profile', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_profile');
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'dc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'dc', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('dc-role-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => DB::table('admin_permissions')->where('slug', '*')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($adminId);
    }

    private function appSettings(): array
    {
        Sanctum::actingAs(User::factory()->create());

        return $this->getJson('/api/config/settings')->assertOk()->json('data');
    }

    public function test_the_profile_tab_is_registered_and_draws_the_upload(): void
    {
        $tab = \App\Admin\Support\PanelSlots::all('account_settings.tab')['profile'] ?? null;
        $this->assertNotNull($tab);
        $this->assertSame('profile.browse-profile-settings', $tab['permission']);

        $this->actingAs($this->admin(), 'admin')->get('/admin/account-settings?tab=profile')->assertOk()
            ->assertSee('name="default_cover"', false)
            ->assertSee(admin_url('profile/profile-settings'), false);
    }

    public function test_an_upload_reaches_the_app_settings_and_a_replacement_removes_the_old_file(): void
    {
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        $shipped = $this->appSettings()['profile_default_cover'];
        $this->assertTrue($shipped === '' || str_contains($shipped, 'profile-default-cover.jpg'), 'nothing uploaded: the picture the feature ships (once it is published to public/), else nothing');
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->post('/admin/profile/profile-settings', ['default_cover' => UploadedFile::fake()->image('a.jpg', 40, 30)])
            ->assertRedirect(admin_url('account-settings?tab=profile'));
        $first = DefaultCover::uploaded();
        $this->assertNotNull($first);
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->assertExists($first);
        $this->assertStringContainsString(basename($first), $this->appSettings()['profile_default_cover'], 'the app learns it with its settings, no app update');

        $this->actingAs($admin, 'admin')->post('/admin/profile/profile-settings', ['default_cover' => UploadedFile::fake()->image('b.png', 40, 30)]);
        $second = DefaultCover::uploaded();
        $this->assertNotSame($first, $second);
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->assertMissing($first);
        $this->assertStringContainsString(basename($second), $this->appSettings()['profile_default_cover']);
    }

    public function test_reset_forgets_the_upload_and_deletes_the_file(): void
    {
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post('/admin/profile/profile-settings', ['default_cover' => UploadedFile::fake()->image('a.jpg', 40, 30)]);
        $path = DefaultCover::uploaded();

        $this->actingAs($admin, 'admin')->post('/admin/profile/profile-settings/reset')->assertRedirect(admin_url('account-settings?tab=profile'));

        $this->assertNull(DefaultCover::uploaded());
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->assertMissing($path);
        $after = $this->appSettings()['profile_default_cover'];
        $this->assertTrue($after === '' || str_contains($after, 'profile-default-cover.jpg'), 'back to what the feature ships');
    }

    public function test_a_non_image_is_refused(): void
    {
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        $this->actingAs($this->admin(), 'admin')->post('/admin/profile/profile-settings', ['default_cover' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('default_cover');
        $this->assertNull(DefaultCover::uploaded());
    }

    public function test_the_feature_ships_the_cover_and_it_is_a_picture_of_the_right_size(): void
    {
        $file = base_path('Modules/Profile/Resources/public/' . DefaultCover::BUNDLED);
        $this->assertFileExists($file);
        [$w, $h] = getimagesize($file);
        $this->assertSame([1080, 760], [$w, $h]);
        $this->assertLessThan(250 * 1024, filesize($file));
    }

    public function test_the_shipped_picture_is_served_from_public_when_the_feature_ships_one(): void
    {
        $this->assertTrue(\App\Support\PublicAssetPaths::matches(DefaultCover::BUNDLED));
        $this->assertFalse(\App\Support\PublicAssetPaths::matches('images/other.webp'));
        $this->assertTrue(\App\Support\PublicAssetPaths::matches('images/flags/eg.svg'), 'the flags keep being served from public/');
    }
}
