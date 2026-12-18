<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Media\MediaFileService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The login screen's background video: the panel uploads one mp4 on the app-appearance
 * page, app-check (public, no token) carries `login_background_video` (full URL or null) + `login_background_video_version`.
 */
class LoginBackgroundVideoTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::disk(MediaFileService::webDisk())->deleteDirectory('login-video');
    }

    private function admin(string $role = 'administrator'): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'login_bg_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'video uploader',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId($role, ['name' => $role]),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function panelPost(string $uri, array $data = [], ?Admin $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as ?? $this->admin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post($uri, $data + ['_token' => csrf_token()]);
    }

    /** A real file on disk (not Laravel's fake): the type is read from the bytes, as for a browser upload. */
    private function realFile(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'login_bg');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function mp4(int $kb = 50): UploadedFile
    {
        // ISO-BMFF header (ftyp/isom) so finfo says video/mp4, padded to the size asked for
        $bytes = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41" . str_repeat("\x00", $kb * 1024);

        return $this->realFile('bg.mp4', $bytes);
    }

    private function stored(): ?string
    {
        return DB::table('settings')->where('key', 'login_background_video')->value('value') ?: null;
    }

    public function test_an_admin_with_other_permissions_but_not_edit_settings_gets_403_on_upload_and_delete(): void
    {
        $suffix = uniqid();
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'login_bg_oth_' . $suffix, 'password' => bcrypt('x'), 'name' => 'other',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('login-bg-oth-' . $suffix, ['name' => 'other']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-settings', 'browse-users'] as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $other = Admin::findOrFail($id);

        $this->panelPost('/admin/app-config/login-video', ['login_background_video' => $this->mp4()], $other)->assertForbidden();
        $this->assertNull($this->stored());

        DB::table('settings')->updateOrInsert(['key' => 'login_background_video'], ['value' => 'login-video/keep.mp4']);
        Cache::flush();
        $this->panelPost('/admin/app-config/login-video/delete', [], $other)->assertForbidden();
        $this->assertSame('login-video/keep.mp4', $this->stored());
    }

}
