<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Admin\Support\DiamondIcon;
use App\Models\Admin;
use App\Services\Media\MediaFileService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\AgencyApp\Support\HostDiamondImage;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The host's diamond has a picture of its own: the agencies register the kind `host` with DiamondIcon, the admin uploads the picture on the
 * agency settings page, and the agency screens draw it where a host's diamonds show (the stock gem until one is uploaded). A save that types
 * a path in place of the file stores nothing.
 */
final class HostDiamondImageTest extends TestCase
{
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }
        foreach (['admin_users', 'settings'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->backupAppSettingsFiles();
        DB::table('settings')->where('key', HostDiamondImage::KEY)->delete();
        Cache::flush();
        Cache::forever('host_agency', 1);

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'hd_' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'host diamond admin',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = Admin::findOrFail($id);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        DB::table('settings')->where('key', HostDiamondImage::KEY)->delete();
        DB::table('admin_role_users')->where('user_id', $this->admin->id)->delete();
        DB::table('admin_users')->where('id', $this->admin->id)->delete();
        Cache::flush();
        parent::tearDown();
    }

    private function store(?string $path): void
    {
        DB::table('settings')->where('key', HostDiamondImage::KEY)->delete();
        if ($path !== null) {
            DB::table('settings')->insert(['key' => HostDiamondImage::KEY, 'value' => $path, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
        // the settings cache as a save leaves it (SettingObserver), so the read does not depend on the test cache store
        $path === null ? Cache::forget(SettingsService::settingCacheKey(HostDiamondImage::KEY)) : Cache::forever(SettingsService::settingCacheKey(HostDiamondImage::KEY), $path);
        $this->app->instance('request', Request::create('/')); // DiamondIcon reads a picture once per request
    }

    public function test_the_agencies_register_the_host_kind_on_its_own_setting(): void
    {
        $this->assertContains('host', DiamondIcon::kinds());

        $this->store(null);
        $this->assertNull(DiamondIcon::url('host'), 'no picture yet: the stock gem');

        $this->store('images/host-gem.png');
        $this->assertStringEndsWith('images/host-gem.png', (string) DiamondIcon::url('host'));
        $this->assertSame(HostDiamondImage::KEY, 'host_diamond_image', 'the key the base names for the host kind');
    }

    public function test_the_agency_screens_draw_the_host_picture_and_the_stock_gem_without_one(): void
    {
        $this->store(null);
        $stock = view('agencyapp::dashboard.agency_stats', ['statsBase' => 'admin'])->render();
        $this->assertMatchesRegularExpression('/data-stat="diamondsAchieved"/', $stock);
        $this->assertStringContainsString('<i class="' . DiamondIcon::FALLBACK_CLASS . '"></i>', $stock, 'no picture: the stock gem');

        $this->store('images/host-gem.png');
        $html = view('agencyapp::dashboard.agency_stats', ['statsBase' => 'admin'])->render();
        $this->assertMatchesRegularExpression('#<img class="pnl-stat__icon pnl-stat__img" src="[^"]*images/host-gem\.png"#', $html, 'the hosts\' diamonds tile shows the uploaded picture');
    }

    public function test_the_settings_page_offers_the_upload_with_the_current_picture(): void
    {
        $this->store('images/host-gem.png');
        $html = $this->actingAs($this->admin, 'admin')->get('/admin/agency-settings?firsttab=host_diamond')->assertStatus(200)->getContent();

        $this->assertMatchesRegularExpression('/<div id="host_diamond" role="tabpanel" >/', $html, 'the picture tab is the open one');
        preg_match('/<div id="host_diamond" role="tabpanel" >(.*?)<\/form>/s', $html, $pane);
        $this->assertNotEmpty($pane);
        $this->assertStringContainsString('enctype="multipart/form-data"', $pane[1]);
        $this->assertStringContainsString('action="' . route('admin.app.settings.update') . '"', $pane[1]);
        $this->assertMatchesRegularExpression('/<input[^>]*type="file"[^>]*name="host_diamond_image"|<input[^>]*name="host_diamond_image"[^>]*type="file"/', $pane[1]);
        $this->assertStringContainsString('images/host-gem.png', $pane[1], 'the current picture shows');
        $this->assertStringNotContainsString('>host_diamond_image<', $html, 'the tab and the field are translated');
    }

    public function test_an_uploaded_picture_is_stored_and_becomes_the_host_diamond(): void
    {
        Storage::fake(MediaFileService::webDisk());
        $this->actingAs($this->admin, 'admin')
            ->from('/admin/agency-settings?firsttab=host_diamond')
            ->post(route('admin.app.settings.update'), [HostDiamondImage::KEY => UploadedFile::fake()->image('gem.png', 64, 64)])
            ->assertRedirect('/admin/agency-settings?firsttab=host_diamond');

        $path = (string) DB::table('settings')->where('key', HostDiamondImage::KEY)->value('value');
        $this->assertMatchesRegularExpression('/\.png$/', $path, 'the stored picture');
        Storage::disk(MediaFileService::webDisk())->assertExists($path);

        Cache::flush();
        $this->app->instance('request', Request::create('/'));
        $this->assertStringEndsWith($path, (string) DiamondIcon::url('host'));
    }

    public function test_a_typed_path_in_place_of_the_file_stores_nothing(): void
    {
        $this->store('images/host-gem.png');
        $this->actingAs($this->admin, 'admin')
            ->from('/admin/agency-settings?firsttab=host_diamond')
            ->post(route('admin.app.settings.update'), [HostDiamondImage::KEY => '../../.env'])
            ->assertRedirect('/admin/agency-settings?firsttab=host_diamond');

        $this->assertSame('images/host-gem.png', DB::table('settings')->where('key', HostDiamondImage::KEY)->value('value'), 'the stored picture stays');
    }

    public function test_a_save_of_the_page_without_a_new_file_keeps_the_picture(): void
    {
        $this->store('images/host-gem.png');
        $this->actingAs($this->admin, 'admin')
            ->from('/admin/agency-settings?firsttab=host_diamond')
            ->post(route('admin.app.settings.update'), [HostDiamondImage::KEY => null])
            ->assertRedirect();

        $this->assertSame('images/host-gem.png', DB::table('settings')->where('key', HostDiamondImage::KEY)->value('value'));
    }

    /** a real file on the disk (UploadedFile::fake() answers the MIME type from the name; the server reads it from the bytes) */
    private function realUpload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'hdi');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, null, null, true);
    }

    public static function notAPicture(): array
    {
        return [
            'an SVG carrying a script' => ['gem.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>'],
            'an HTML page named .png' => ['gem.png', '<!doctype html><html><body><script>alert(document.cookie)</script></body></html>'],
        ];
    }

    /**
     * Jamal 11-17: the upload is judged by what the file is, not by its name: an SVG with a script and an HTML page named .png are refused, nothing
     * is stored on the disk and the picture already set stays.
     *
     * @dataProvider notAPicture
     */
    public function test_a_file_that_is_not_a_picture_is_refused_whatever_its_name(string $name, string $content): void
    {
        $disk = Storage::fake(MediaFileService::webDisk());
        $this->store('images/host-gem.png');

        $response = $this->actingAs($this->admin, 'admin')
            ->from('/admin/agency-settings?firsttab=host_diamond')
            ->post(route('admin.app.settings.update'), [HostDiamondImage::KEY => $this->realUpload($name, $content)]);

        $this->assertSame(422, $response->getStatusCode(), 'refused');
        $this->assertSame([], $disk->allFiles(), 'nothing is stored');
        $this->assertSame('images/host-gem.png', DB::table('settings')->where('key', HostDiamondImage::KEY)->value('value'), 'the picture set stays');
    }
}
