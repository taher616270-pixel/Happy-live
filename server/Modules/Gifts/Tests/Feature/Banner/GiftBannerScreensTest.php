<?php

namespace Modules\Gifts\Tests\Feature\Banner;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Gifts\Entities\GiftBannerRange;
use Modules\Gifts\Support\GiftBannerLook;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two panel places of the gift banner (owner 2026-11-11): the screen "Gift banner ranges" (one row per coin range and its strip) and the
 * "Gift banner" section of Gift Settings (the threshold a gift must reach to draw a strip, and the default strip).
 */
class GiftBannerScreensTest extends TestCase
{
    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        Cache::forget('app_feature_status_gifts');
        Cache::forget(GiftBannerRange::CACHE_KEY);
        config(['app.debug' => true]);
        app()->setLocale('en');

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gift-banner-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-GIFT-BANNER', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::find($adminId), 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        Storage::fake(Common::webDisk());
        Storage::fake((string) config('admin.upload.disk', 'admin'));
        DB::table('f_gifts__banner_ranges')->delete();
        $this->forgetSettings();
    }

    protected function tearDown(): void
    {
        $this->forgetSettings();
        Cache::forget(GiftBannerRange::CACHE_KEY);
        parent::tearDown();
    }

    private function forgetSettings(): void
    {
        $keys = ['total_gift_price', GiftBannerLook::DEFAULT_IMAGE_KEY, GiftBannerLook::DEFAULT_TYPE_KEY];
        Setting::whereIn('key', $keys)->get()->each->delete();
        foreach ($keys as $key) {
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        // the test cache is the in-process array store: nothing a rolled-back test cached may answer the next one
        DB::table('settings')->whereIn('key', $keys)->delete();
        Cache::flush();
    }

    private function page(string $uri): string
    {
        $response = $this->get($uri);
        $response->assertStatus(200);
        $this->assertNoAdminExceptionPanel($response, $uri);

        return $response->getContent();
    }

    private function payload(int $min, ?int $max, array $extra = []): array
    {
        return $extra + [
            'min_coins' => $min,
            'max_coins' => $max === null ? '' : $max,
            'banner_image' => $this->svga(),
            'image_type' => 'svga',
            'status' => 'on',
        ];
    }

    private function svga(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('strip.svga', gzcompress(chr(10) . chr(3) . '2.0' . str_repeat('svga-frame', 40)));
    }

    private function rangeRow(int $min, ?int $max, bool $on = true): int
    {
        return (int) GiftBannerRange::create(['min_coins' => $min, 'max_coins' => $max, 'banner_image' => 'files/x.svga', 'image_type' => 'svga', 'status' => $on])->id;
    }

    public function test_the_ranges_grid_and_the_form_open_and_list_the_ranges_from_smallest(): void
    {
        $this->rangeRow(10000, 19999);
        $this->rangeRow(2000, 9999);

        $html = $this->page('/admin/gift-banner-ranges');
        $this->assertLessThan(strpos($html, '10,000'), strpos($html, '2,000'), 'the smallest range is the first row');
        $this->assertStringContainsString('gift-banner-ranges/create', $html);

        $this->assertStringContainsString('min_coins', $this->page('/admin/gift-banner-ranges/create'));
    }

    public function test_an_open_ended_range_is_shown_as_and_above(): void
    {
        $this->rangeRow(20000, null);

        $this->assertStringContainsString('and above', $this->page('/admin/gift-banner-ranges'));
    }

    public function test_a_range_is_saved_with_its_strip(): void
    {
        $this->post('/admin/gift-banner-ranges', $this->payload(2000, 9999))->assertStatus(302);

        $row = GiftBannerRange::query()->first();
        $this->assertNotNull($row, 'the range was not saved');
        $this->assertSame([2000, 9999], [(int) $row->min_coins, (int) $row->max_coins]);
        $this->assertNotSame('', (string) $row->banner_image);
        $this->assertSame('svga', $row->image_type);
        $this->assertTrue((bool) $row->status);
    }

    public function test_a_blank_end_is_saved_as_open_not_as_zero(): void
    {
        $this->post('/admin/gift-banner-ranges', $this->payload(20000, null))->assertStatus(302);

        $row = GiftBannerRange::query()->first();
        $this->assertNotNull($row);
        $this->assertNull($row->max_coins);
    }

    public function test_a_range_that_shares_a_coin_with_an_active_one_is_refused(): void
    {
        $this->rangeRow(2000, 9999);

        $this->post('/admin/gift-banner-ranges', $this->payload(9999, 20000))->assertStatus(302);

        $this->assertSame(1, GiftBannerRange::query()->count(), 'the overlapping range must not be saved');
    }

    public function test_a_range_next_to_another_is_saved(): void
    {
        $this->rangeRow(2000, 9999);

        $this->post('/admin/gift-banner-ranges', $this->payload(10000, 19999))->assertStatus(302);

        $this->assertSame(2, GiftBannerRange::query()->count());
    }

    public function test_an_end_below_the_start_is_refused(): void
    {
        $this->post('/admin/gift-banner-ranges', $this->payload(5000, 4000))->assertStatus(302);

        $this->assertSame(0, GiftBannerRange::query()->count());
    }

    public function test_a_range_above_the_coin_ceiling_is_refused(): void
    {
        $this->post('/admin/gift-banner-ranges', $this->payload(9_000_000_000_000_001, null))->assertStatus(302);

        $this->assertSame(0, GiftBannerRange::query()->count());
    }

    public function test_a_range_that_is_off_may_overlap_an_active_one(): void
    {
        $this->rangeRow(2000, 9999);

        $this->post('/admin/gift-banner-ranges', $this->payload(3000, 4000, ['status' => 'off']))->assertStatus(302);

        $this->assertSame(2, GiftBannerRange::query()->count());
    }

    public function test_editing_a_range_does_not_collide_with_itself(): void
    {
        $id = $this->rangeRow(2000, 9999);

        $this->put('/admin/gift-banner-ranges/' . $id, ['min_coins' => 2000, 'max_coins' => 12000, 'image_type' => 'svga', 'status' => 'on'])->assertStatus(302);

        $this->assertSame(12000, (int) GiftBannerRange::query()->find($id)->max_coins);
    }

    public function test_only_an_svga_strip_is_offered_and_accepted_for_a_range(): void
    {
        $html = $this->page('/admin/gift-banner-ranges/create');
        $this->assertStringContainsString('value="svga"', $html, 'svga is the one type offered');
        foreach (['mp4', 'vap', 'alpha'] as $other) {
            $this->assertStringNotContainsString('value="' . $other . '"', $html, $other . ' is not offered: the app draws SVGA only');
        }

        $png = UploadedFile::fake()->image('strip.png', 10, 10);
        $this->post('/admin/gift-banner-ranges', $this->payload(2000, 9999, ['banner_image' => $png, 'image_type' => 'image']))->assertStatus(302);
        $this->assertSame(0, GiftBannerRange::query()->count(), 'a picture is not an SVGA strip');

        $this->post('/admin/gift-banner-ranges', $this->payload(2000, 9999, ['image_type' => 'mp4']))->assertStatus(302);
        $this->assertSame(1, GiftBannerRange::query()->count(), 'the file is an SVGA: the posted type does not decide, the file does');
        $this->assertSame('svga', GiftBannerRange::query()->first()->image_type);
    }

    public function test_a_default_strip_that_is_not_an_svga_is_refused_and_not_stored(): void
    {
        $this->post('/admin/gift-settings/banner', [
            'gift_banner_default' => UploadedFile::fake()->image('d.png', 10, 10),
            'gift_banner_default_type' => 'svga',
        ])->assertStatus(302);

        $this->assertNull(GiftBannerLook::for(5000, 0));
        $this->assertFalse(Setting::where('key', GiftBannerLook::DEFAULT_IMAGE_KEY)->exists());
        $this->assertSame([], Storage::disk(Common::webDisk())->allFiles(), 'a refused file is not kept');
    }

    public function test_a_default_type_other_than_svga_is_refused(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.svga');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');

        $this->post('/admin/gift-settings/banner', ['gift_banner_default_type' => 'mp4'])->assertStatus(302);

        $this->assertSame('svga', GiftBannerLook::for(5000, 0)['type']);
    }

    public function test_the_gift_settings_page_has_the_banner_section_with_the_stored_values(): void
    {
        (new \App\Services\SettingsService())->set('total_gift_price', '3500');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.png');

        $html = $this->page('/admin/gift-settings');

        $this->assertStringContainsString('gift-settings/banner', $html);
        $this->assertStringContainsString('name="total_gift_price"', $html);
        $this->assertStringContainsString('value="3500"', $html);
        $this->assertStringContainsString('name="gift_banner_default_reset"', $html, 'a stored default can be put back to the app strip');
    }

    public function test_the_threshold_and_a_default_strip_are_saved_from_gift_settings(): void
    {
        $this->post('/admin/gift-settings/banner', [
            'total_gift_price' => '4000',
            'gift_banner_default' => $this->svga(),
            'gift_banner_default_type' => 'svga',
        ])->assertStatus(302);

        $this->assertSame('4000', (string) \App\Services\SettingsService::getSettingValue('total_gift_price'));
        $this->assertNotSame('', (string) \App\Services\SettingsService::getSettingValue(GiftBannerLook::DEFAULT_IMAGE_KEY));
        $this->assertSame(\App\Services\SettingsService::getSettingValue(GiftBannerLook::DEFAULT_TYPE_KEY), GiftBannerLook::for(5000, 0)['type'], 'the saved default is what the look answers');
        $this->assertSame('svga', GiftBannerLook::for(5000, 0)['type']);
    }

    public function test_a_blank_threshold_removes_the_row_so_the_reader_default_applies(): void
    {
        (new \App\Services\SettingsService())->set('total_gift_price', '4000');

        $this->post('/admin/gift-settings/banner', ['total_gift_price' => ''])->assertStatus(302);

        $this->assertFalse(Setting::where('key', 'total_gift_price')->exists());
    }

    public function test_back_to_the_app_strip_removes_the_default(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.png');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');

        $this->post('/admin/gift-settings/banner', ['gift_banner_default_reset' => '1'])->assertStatus(302);

        $this->assertNull(GiftBannerLook::for(5000, 0));
        $this->assertFalse(Setting::where('key', GiftBannerLook::DEFAULT_IMAGE_KEY)->exists());
    }

    public function test_saving_only_the_threshold_keeps_the_default_strip(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.png');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');

        $this->post('/admin/gift-settings/banner', ['total_gift_price' => '5000'])->assertStatus(302);

        $this->assertSame('files/default.png', GiftBannerLook::for(5000, 0)['img']);
    }

    public function test_a_threshold_above_the_coin_ceiling_or_not_a_number_is_refused(): void
    {
        (new \App\Services\SettingsService())->set('total_gift_price', '2500');

        foreach (['9000000000000001', 'abc', '-5'] as $bad) {
            $this->post('/admin/gift-settings/banner', ['total_gift_price' => $bad])->assertStatus(302);
            $this->assertSame('2500', (string) \App\Services\SettingsService::getSettingValue('total_gift_price'), "'{$bad}' must not be saved");
        }
    }

    public function test_an_admin_with_only_the_browse_permission_sees_the_list_without_the_add_button(): void
    {
        $this->rangeRow(2000, 9999);
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gift-banner-ro-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GIFT-BANNER-RO', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'QA gift banner reader ' . uniqid(), 'slug' => 'qa-gb-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        // the installer plants the feature's permissions; a tree whose rows are not there yet gets this one
        $permissionId = DB::table('admin_permissions')->where('slug', 'gifts.browse-banner-ranges')->value('id')
            ?? DB::table('admin_permissions')->insertGetId([
                'name' => 'Browse gift banner ranges', 'slug' => 'gifts.browse-banner-ranges', 'http_method' => '', 'http_path' => '',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $html = $this->page('/admin/gift-banner-ranges');

        $this->assertStringContainsString('2,000', $html);
        $this->assertStringNotContainsString('gift-banner-ranges/create', $html, 'no create permission: no add button');
    }

    public function test_the_menu_and_the_permissions_of_the_screen_are_declared_by_the_feature(): void
    {
        $feature = json_decode((string) file_get_contents(module_path('Gifts', 'feature.json')), true);

        $menu = array_column($feature['slots']['panel_menu'][0]['children'], 'permission', 'uri');
        $this->assertSame('gifts.browse-banner-ranges', $menu['gift-banner-ranges'] ?? null);
        $this->assertSame('gift-settings', array_key_last($menu), 'the settings page stays the last one of the section');

        $keys = array_column($feature['slots']['panel_permissions'], 'key');
        foreach (['browse', 'create', 'edit', 'delete'] as $verb) {
            $this->assertContains('gifts.' . $verb . '-banner-ranges', $keys);
        }
        $this->assertContains('f_gifts__banner_ranges', $feature['slots']['data']['tables']);
    }
}
