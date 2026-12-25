<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use Modules\VoiceRooms\Admin\Controllers\RoomSettingsController;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * "Back to default" on a mic picture (room-settings, microphone tab).
 *
 * What the app does with the config payload (read in app/lib): _cacheMicImageIfChanged() returns at once
 * when mic_images.open/close is empty, and empty_seat_widget / locked_seat_widget draw Image.asset(seat / lock_seat)
 * when no cached file is set. So an empty value in `mic_images` IS the bundled default for a new install; a device that
 * already cached the custom picture keeps it until the app clears that Hive key (app-side follow-up, not a server thing).
 */
class RoomSettingsMicResetTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the media disk of this process only: on the real one, a test process beside this one deletes or lists the same pictures */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
    }

    private function limitedAdmin(): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'i757_low_' . $suffix, 'password' => bcrypt('x'), 'name' => 'low',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('i757-low-' . $suffix, ['name' => 'low']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'browse-room-settings';
        $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($adminId);
    }

    private function postAsLimited(string $uri, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->limitedAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()]);
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i757_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'test admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function reset(string $field)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings/reset-mic-image', ['field' => $field, '_token' => csrf_token()]);
    }

    private function micImages(): array
    {
        return $this->postJson('/api/config/app-check', ['version' => '40', 'version_name' => '1.0.40', 'OS' => 'Android'])
            ->assertOk()->json('mic_images');
    }

    private function putFile(string $path): void
    {
        $disk = \App\Services\Media\MediaFileService::webDisk();
        Storage::disk($disk)->put($path, 'x');
    }

    private function exists(string $path): bool
    {
        return Storage::disk(\App\Services\Media\MediaFileService::webDisk())->exists($path);
    }

    public function test_reset_forgets_the_custom_picture_deletes_its_file_and_the_api_goes_back_to_empty(): void
    {
        $path = 'images/i757_' . uniqid() . '.png';
        $this->putFile($path);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);
        $this->assertSame($path, $this->micImages()['open']);

        $this->reset('open_mic_image')->assertStatus(302);

        $this->assertFalse(DB::table('configs')->where('name', 'open_mic_image')->exists());
        $this->assertSame('', $this->micImages()['open'], 'empty -> the app draws its bundled seat picture');
        $this->assertFalse($this->exists($path), 'the uploaded file is deleted');
    }

    public function test_reset_of_one_picture_leaves_the_other_alone(): void
    {
        $open = 'images/i757_o_' . uniqid() . '.png';
        $close = 'images/i757_c_' . uniqid() . '.png';
        $this->putFile($open);
        $this->putFile($close);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $open]);
        DB::table('configs')->updateOrInsert(['name' => 'close_mic_image'], ['value' => $close]);

        $this->reset('open_mic_image');

        $this->assertSame($close, DB::table('configs')->where('name', 'close_mic_image')->value('value'));
        $this->assertTrue($this->exists($close));
        $this->exists($open) && $this->fail('the reset picture file stayed');
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($close);
    }

    public function test_a_file_another_row_still_points_at_is_not_deleted(): void
    {
        $path = 'images/i757_shared_' . uniqid() . '.png';
        $this->putFile($path);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);
        DB::table('configs')->updateOrInsert(['name' => 'close_mic_image'], ['value' => $path]);

        $this->reset('open_mic_image');

        $this->assertFalse(DB::table('configs')->where('name', 'open_mic_image')->exists());
        $this->assertTrue($this->exists($path), 'the close picture still uses this file');
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($path);
    }

    public function test_a_stored_value_outside_images_is_never_deleted(): void
    {
        $path = 'gifts/i757_' . uniqid() . '.png';
        $this->putFile($path);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);

        $this->reset('open_mic_image');

        $this->assertFalse(DB::table('configs')->where('name', 'open_mic_image')->exists());
        $this->assertTrue($this->exists($path), 'not an upload of this screen: only the setting is cleared');
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($path);
    }

    public function test_only_the_two_mic_keys_can_be_reset(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'room_rule'], ['value' => 'keep me']);

        $this->reset('room_rule')->assertStatus(422);

        $this->assertSame('keep me', DB::table('configs')->where('name', 'room_rule')->value('value'));
    }

    public function test_the_defaults_exist_and_the_page_shows_them_beside_the_current_one(): void
    {
        foreach (RoomSettingsController::MIC_DEFAULTS as $rel) {
            $this->assertFileExists(public_path($rel));
        }

        $path = 'images/i757_page_' . uniqid() . '.png';
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/room-settings?firsttab=microphone_settings')->assertOk()->getContent();

        // ONE picture per control - the custom open one replaces its default, the close one (no upload) shows the default
        $this->assertStringNotContainsString('mic-defaults/seat.png', $html);
        $this->assertStringContainsString('mic-defaults/lock_seat.png', $html);
        $this->assertStringContainsString('form="reset-open_mic_image"', $html, 'a custom picture gets the button');
        $this->assertStringNotContainsString('form="reset-close_mic_image"', $html, 'no custom close picture, nothing to reset');
        $this->assertStringContainsString('data-anim="image" data-autoplay="1"', $html);
    }

    public function test_a_stored_path_with_dot_dot_is_never_deleted(): void
    {
        $victim = 'secret_i762_' . uniqid() . '.png';
        $this->putFile($victim);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => 'images/../' . $victim]);

        $this->reset('open_mic_image');

        $this->assertFalse(DB::table('configs')->where('name', 'open_mic_image')->exists());
        $this->assertTrue($this->exists($victim), 'images/../x must not reach a file outside images/');
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($victim);
    }

    public function test_a_file_a_settings_row_still_points_at_is_not_deleted(): void
    {
        $path = 'images/i762_mode_' . uniqid() . '.png';
        $this->putFile($path);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);
        DB::table('settings')->updateOrInsert(['key' => 'room_mode_image_2'], ['value' => $path]);

        $this->reset('open_mic_image');

        $this->assertTrue($this->exists($path), 'a room-mode picture (settings) still uses this file');
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($path);
    }

    public function test_an_account_without_the_edit_permission_cannot_reset_the_global_picture(): void
    {
        $path = 'images/i757_noperm_' . uniqid() . '.png';
        $this->putFile($path);
        DB::table('configs')->updateOrInsert(['name' => 'open_mic_image'], ['value' => $path]);

        $this->postAsLimited('/admin/room-settings/reset-mic-image', ['field' => 'open_mic_image'])->assertForbidden();

        $this->assertSame($path, DB::table('configs')->where('name', 'open_mic_image')->value('value'));
        $this->assertTrue($this->exists($path));
        Storage::disk(\App\Services\Media\MediaFileService::webDisk())->delete($path);
    }}
