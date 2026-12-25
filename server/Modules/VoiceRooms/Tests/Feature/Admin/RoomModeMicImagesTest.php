<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Every room mode has its own open / closed mic picture.
 * App-check publishes room_modes[].mic_images.{open,close} = the mode's own picture, else the global one
 * (configs open_mic_image / close_mic_image), else '' (the app keeps its bundled seat picture).
 */
class RoomModeMicImagesTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\VoiceRooms\Tests\Support\RegistersRoomModes;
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
            'email' => 'i759_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'test admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function setting(string $key, ?string $value): void
    {
        $value === null
            ? DB::table('settings')->where('key', $key)->delete()
            : DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        RoomModeService::forgetMeta();
    }

    private function global(string $name, ?string $value): void
    {
        $value === null
            ? DB::table('configs')->where('name', $name)->delete()
            : DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
    }

    private function published(int $mode): array
    {
        $modes = $this->postJson('/api/config/app-check', ['version' => '40', 'version_name' => '1.0.40', 'OS' => 'Android'])
            ->assertOk()->json('room_modes');

        return collect($modes)->firstWhere('id', $mode)['mic_images'];
    }

    private function send(string $uri, array $data, array $files = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()] + $files);
    }

    private function disk()
    {
        return Storage::disk(\App\Services\Media\MediaFileService::webDisk());
    }

    public function test_a_mode_with_its_own_picture_publishes_it(): void
    {
        $this->global('open_mic_image', 'images/global_open.png');
        $this->setting(RoomModeService::micKey(2, 'open'), 'images/mode2_open.png');
        $this->setting(RoomModeService::micKey(1, 'open'), null);

        $this->assertSame('images/mode2_open.png', $this->published(2)['open']);
        $this->assertSame('images/global_open.png', $this->published(1)['open'], 'another mode is not affected');
    }

    public function test_a_mode_without_its_own_picture_falls_back_to_the_global_one_per_side(): void
    {
        $this->global('open_mic_image', 'images/global_open.png');
        $this->global('close_mic_image', null);
        $this->setting(RoomModeService::micKey(3, 'open'), null);
        $this->setting(RoomModeService::micKey(3, 'close'), null);

        $this->assertSame(['open' => 'images/global_open.png', 'close' => ''], $this->published(3));
    }

    public function test_without_any_picture_it_is_empty_so_the_app_keeps_its_bundled_one(): void
    {
        $this->global('open_mic_image', null);
        $this->global('close_mic_image', null);
        $this->setting(RoomModeService::micKey(3, 'open'), null);
        $this->setting(RoomModeService::micKey(3, 'close'), null);

        $this->assertSame(['open' => '', 'close' => ''], $this->published(3));
    }

    public function test_reset_clears_only_that_modes_picture_and_never_the_global_one(): void
    {
        $own = 'images/i759_own_' . uniqid() . '.png';
        $glob = 'images/i759_glob_' . uniqid() . '.png';
        $other = 'images/i759_other_' . uniqid() . '.png';
        foreach ([$own, $glob, $other] as $p) {
            $this->disk()->put($p, 'x');
        }
        $this->global('open_mic_image', $glob);
        $this->setting(RoomModeService::micKey(2, 'open'), $own);
        $this->setting(RoomModeService::micKey(6, 'open'), $other);

        $this->send('/admin/room-settings/reset-mode-mic-image', ['mode' => '2', 'which' => 'open'])->assertStatus(302);

        $this->assertSame($glob, $this->published(2)['open'], 'back to the global picture');
        $this->assertSame($other, $this->published(6)['open'], 'another mode keeps its own');
        $this->assertFalse($this->disk()->exists($own), 'its own file is deleted');
        $this->assertTrue($this->disk()->exists($glob), 'the global file is untouched');
        $this->assertSame($glob, DB::table('configs')->where('name', 'open_mic_image')->value('value'));
        $this->disk()->delete([$glob, $other]);
    }

    public function test_reset_refuses_a_mode_or_side_that_does_not_exist(): void
    {
        $this->setting(RoomModeService::micKey(2, 'open'), 'images/keep.png');

        $this->send('/admin/room-settings/reset-mode-mic-image', ['mode' => '4', 'which' => 'open'])->assertStatus(422);
        $this->send('/admin/room-settings/reset-mode-mic-image', ['mode' => '2', 'which' => 'x'])->assertStatus(422);

        $this->assertSame('images/keep.png', RoomModeService::micImage(2, 'open'));
    }

    public function test_the_mode_form_saves_an_uploaded_mic_picture(): void
    {
        $this->setting(RoomModeService::micKey(2, 'close'), null);
        $data = [];
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $data['mode_' . $id] = '1';
        }

        $this->send('/admin/room-settings/modes', $data, ['mode_mic_close_2' => UploadedFile::fake()->image('c.png')])->assertStatus(302);

        $path = RoomModeService::micImage(2, 'close');
        $this->assertNotNull($path);
        $this->assertTrue($this->disk()->exists($path));
        $this->disk()->delete($path);
    }

    public function test_the_page_has_both_fields_and_the_reset_button_for_a_mode_that_has_its_own(): void
    {
        $this->setting(RoomModeService::micKey(2, 'open'), 'images/i759_page.png');
        $this->setting(RoomModeService::micKey(2, 'close'), null);
        $this->app['auth']->forgetGuards();

        $html = $this->actingAs($this->admin(), 'admin')->get('/admin/room-settings?firsttab=room_modes')->assertOk()->getContent();

        $this->assertStringContainsString('name="mode_mic_open_2"', $html);
        $this->assertStringContainsString('name="mode_mic_close_2"', $html);
        $this->assertStringContainsString('form="reset-mode-mic-2-open"', $html);
        $this->assertStringNotContainsString('form="reset-mode-mic-2-close"', $html);
    }

    public function test_an_account_without_the_edit_permission_cannot_reset_a_mode_picture(): void
    {
        $path = 'images/i759_noperm_' . uniqid() . '.png';
        $this->disk()->put($path, 'x');
        $this->setting(RoomModeService::micKey(2, 'open'), $path);

        $this->postAsLimited('/admin/room-settings/reset-mode-mic-image', ['mode' => '2', 'which' => 'open'])->assertForbidden();

        $this->assertSame($path, RoomModeService::micImage(2, 'open'));
        $this->assertTrue($this->disk()->exists($path));
        $this->disk()->delete($path);
    }

    public function test_a_file_the_global_picture_also_uses_is_not_deleted_when_the_mode_resets(): void
    {
        $path = 'images/i759_shared_' . uniqid() . '.png';
        $this->disk()->put($path, 'x');
        $this->global('open_mic_image', $path);
        $this->setting(RoomModeService::micKey(2, 'open'), $path);

        $this->send('/admin/room-settings/reset-mode-mic-image', ['mode' => '2', 'which' => 'open'])->assertStatus(302);

        $this->assertNull(RoomModeService::micImage(2, 'open'));
        $this->assertTrue($this->disk()->exists($path), 'the global picture still uses this file');
        $this->assertSame($path, DB::table('configs')->where('name', 'open_mic_image')->value('value'));
        $this->disk()->delete($path);
    }

    public function test_a_file_another_mode_also_uses_is_not_deleted_when_one_mode_resets(): void
    {
        $path = 'images/i759_twomodes_' . uniqid() . '.png';
        $this->disk()->put($path, 'x');
        $this->setting(RoomModeService::micKey(2, 'open'), $path);
        $this->setting(RoomModeService::micKey(6, 'open'), $path);

        $this->send('/admin/room-settings/reset-mode-mic-image', ['mode' => '2', 'which' => 'open'])->assertStatus(302);

        $this->assertTrue($this->disk()->exists($path), 'mode 6 still uses this file (settings table)');
        $this->disk()->delete($path);
    }}
