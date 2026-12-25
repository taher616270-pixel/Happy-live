<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use App\Models\Admin;
use App\Support\VersionPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Modules\VoiceRooms\Support\DefaultRoomBackground;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The rooms have a default background of their own, with no store and no add-on. A picture ships with the rooms, the admin may
 * upload another in Room Settings > Room background and go back to the shipped one, and what an admin already uploaded through the room backgrounds add-on
 * (the same `default_room_background` row) stays.
 */
class RoomDefaultBackgroundSettingTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the media disk of this process only: on the real one, a test process beside this one deletes or lists the same pictures */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(\App\Services\Media\MediaFileService::webDisk());
        DB::table('configs')->where('name', 'default_room_background')->delete();
        Cache::flush();
        DefaultRoomBackground::forget();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'rdb_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'default bg',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function send(string $uri, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()]);
    }

    private function appCheck(): ?string
    {
        return $this->postJson('/api/config/app-check', ['version' => '40', 'version_name' => '1.0.40', 'OS' => 'Android'])
            ->assertOk()->json('default_room_background');
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(\App\Services\Media\MediaFileService::webDisk());
    }

    public function test_the_picture_ships_with_the_rooms(): void
    {
        $this->assertFileExists(base_path('Modules/VoiceRooms/Resources/public/images/room-defaults/background.webp'));
        $this->assertStringEndsWith('/' . DefaultRoomBackground::SHIPPED, DefaultRoomBackground::shipped());
    }

    public function test_with_nothing_set_the_app_check_and_the_room_answer_the_shipped_picture_no_add_on_asked(): void
    {
        // the room backgrounds store is not installed here: its switch is closed and no row of it exists
        DB::table('app_features')->where('slug', 'room_backgrounds')->delete();

        $this->assertSame(DefaultRoomBackground::shipped(), $this->appCheck());
        $this->assertSame(DefaultRoomBackground::shipped(), DefaultRoomBackground::get());
    }

    public function test_a_default_an_admin_uploaded_before_through_the_add_on_stays_as_it_was(): void
    {
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => 'room_backgrounds-catalogue/old.png']);
        Cache::forget('all_configs');
        DefaultRoomBackground::forget();

        $this->assertSame('room_backgrounds-catalogue/old.png', $this->appCheck());
        $this->assertSame('room_backgrounds-catalogue/old.png', DefaultRoomBackground::get());
    }

    public function test_the_admin_uploads_a_picture_and_it_is_the_default_at_once(): void
    {
        $this->send('/admin/room-settings', ['default_room_background' => UploadedFile::fake()->image('bg.png', 1080, 2340)])->assertStatus(302);

        $stored = (string) DB::table('configs')->where('name', 'default_room_background')->value('value');
        $this->assertStringStartsWith('images/', $stored);
        $this->assertTrue($this->disk()->exists($stored), 'the file is on the media disk');
        $this->assertSame($stored, $this->appCheck());
    }

    public function test_a_file_that_is_not_a_picture_is_refused_and_the_default_stays(): void
    {
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => 'images/keep.png']);
        Cache::forget('all_configs');

        $this->send('/admin/room-settings', ['default_room_background' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);

        $this->assertSame('images/keep.png', DB::table('configs')->where('name', 'default_room_background')->value('value'));
    }

    public function test_back_to_default_forgets_the_row_deletes_the_uploaded_file_and_the_shipped_picture_is_back(): void
    {
        $path = 'images/rdb_' . uniqid() . '.png';
        $this->disk()->put($path, 'x');
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => $path]);
        Cache::forget('all_configs');
        DefaultRoomBackground::forget();
        $this->assertSame($path, $this->appCheck());

        $this->send('/admin/room-settings/reset-mic-image', ['field' => 'default_room_background'])->assertStatus(302);

        $this->assertFalse(DB::table('configs')->where('name', 'default_room_background')->exists());
        $this->assertFalse($this->disk()->exists($path), 'the uploaded file is deleted');
        $this->assertSame(DefaultRoomBackground::shipped(), $this->appCheck());
    }

    public function test_back_to_default_never_deletes_a_file_the_add_on_wrote_outside_images(): void
    {
        $old = 'room_backgrounds-catalogue/old-' . uniqid() . '.png';
        $this->disk()->put($old, 'x');
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => $old]);
        Cache::forget('all_configs');

        $this->send('/admin/room-settings/reset-mic-image', ['field' => 'default_room_background'])->assertStatus(302);

        $this->assertFalse(DB::table('configs')->where('name', 'default_room_background')->exists());
        $this->assertTrue($this->disk()->exists($old), 'a file this screen did not upload is left alone');
        $this->disk()->delete($old);
    }

    public function test_the_shared_cache_keeps_only_what_the_admin_set_never_a_full_address_of_this_request(): void
    {
        // nothing set: what is cached is "none" (''), so the address of the shipped picture is built at each read from the request's own origin and no
        // request can leave its host in the cache for the others (a request with a Host of its own, on a server whose APP_URL is not real)
        DefaultRoomBackground::get();

        $this->assertSame('', Cache::get(DefaultRoomBackground::CACHE_KEY));

        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => 'images/zz-kept.png']);
        Cache::forget('all_configs');
        DefaultRoomBackground::forget();
        DefaultRoomBackground::get();

        $this->assertSame('images/zz-kept.png', Cache::get(DefaultRoomBackground::CACHE_KEY));
    }

    public function test_back_to_default_never_follows_a_dot_dot_out_of_images(): void
    {
        $outside = 'chat/zz-' . uniqid() . '.png';
        $this->disk()->put($outside, 'x');
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => 'images/../' . $outside]);
        Cache::forget('all_configs');

        $this->send('/admin/room-settings/reset-mic-image', ['field' => 'default_room_background'])->assertStatus(302);

        $this->assertFalse(DB::table('configs')->where('name', 'default_room_background')->exists());
        $this->assertTrue($this->disk()->exists($outside), 'a path with .. is never deleted');
        $this->disk()->delete($outside);
    }

    public function test_an_admin_who_may_only_browse_the_settings_can_neither_upload_nor_reset(): void
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'rdb_low_' . $suffix, 'password' => bcrypt('x'), 'name' => 'low', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('rdb-low-' . $suffix, ['name' => 'low']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $slug = 'browse-room-settings';
        $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('configs')->insert(['name' => 'default_room_background', 'value' => 'images/zz-protected.png']);
        Cache::forget('all_configs');

        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($adminId), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings', ['default_room_background' => UploadedFile::fake()->image('bg.png', 100, 200), '_token' => csrf_token()])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($adminId), 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/room-settings/reset-mic-image', ['field' => 'default_room_background', '_token' => csrf_token()])->assertForbidden();

        $this->assertSame('images/zz-protected.png', DB::table('configs')->where('name', 'default_room_background')->value('value'));
    }

    private function olderAddOnTookTheKey(int $status): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'room_backgrounds'], ['name' => 'Room Backgrounds', 'name_ar' => 'x', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('app_feature_status_room_backgrounds');
        \App\Support\FeatureSwitch::flush();
        VersionPayload::flush();
        VersionPayload::register('default_room_background', 'room_backgrounds', fn () => 'the-add-on-answer');
        VoiceRoomsServiceProvider::registerFeatureRegistrations();
    }

    private function withPartsRestored(callable $body): void
    {
        $parts = new \ReflectionProperty(VersionPayload::class, 'parts');
        $parts->setAccessible(true);
        $before = $parts->getValue();
        try {
            $body();
        } finally {
            $parts->setValue(null, $before);
        }
    }

    public function test_an_older_room_backgrounds_add_on_that_took_the_key_first_does_not_stop_the_boot(): void
    {
        $this->withPartsRestored(function (): void {
            // the server updated voice_rooms but not room_backgrounds (older than 1.3.21, open): nothing throws, and the rooms' answer is the one the app gets
            $this->olderAddOnTookTheKey(1);

            $expected = method_exists(VersionPayload::class, 'takeOver') ? DefaultRoomBackground::get() : 'the-add-on-answer';
            $this->assertSame($expected, VersionPayload::all()['default_room_background'], 'the rooms own the key where the base can move it, else the add-on keeps it');
        });
    }

    public function test_an_older_room_backgrounds_add_on_that_is_installed_but_closed_does_not_leave_the_app_without_a_default(): void
    {
        $this->withPartsRestored(function (): void {
            // a fresh install holds the add-on CLOSED: its key must not take the default away from the cold start
            $this->olderAddOnTookTheKey(0);

            if (method_exists(VersionPayload::class, 'takeOver')) {
                $this->assertSame(DefaultRoomBackground::get(), VersionPayload::all()['default_room_background']);
            } else {
                // the base before takeOver: the closed add-on's key is skipped and the answer is empty, as it always was there
                $this->assertArrayNotHasKey('default_room_background', VersionPayload::all());
            }
        });
    }

    public function test_the_rooms_register_the_key_themselves_when_no_add_on_did(): void
    {
        $parts = new \ReflectionProperty(VersionPayload::class, 'parts');
        $parts->setAccessible(true);
        $before = $parts->getValue();
        try {
            VersionPayload::flush();

            VoiceRoomsServiceProvider::registerFeatureRegistrations();

            $this->assertSame(DefaultRoomBackground::get(), VersionPayload::value('default_room_background'));
            $this->assertSame('voice_rooms', $parts->getValue()['default_room_background']['owner']);
        } finally {
            $parts->setValue(null, $before);
        }
    }
}
