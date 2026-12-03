<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Banners\Admin\Controllers\CountryHomeCarouselController;
use Tests\Feature\Regression\RegressionTestCase;

/** The form removes the image file BEFORE it deletes the row: a delete the banners feature refuses (a paid placement still running, a paid request waiting) must lose neither the row nor the file. */
final class BannerDeleteKeepsImageTest extends RegressionTestCase
{

    private int $country;
    private int $acct;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = DB::table('countries')->insertGetId(['name' => 'BD-' . uniqid(), 'e_name' => 'BD', 'coins' => 1000, 'phone_code' => '000', 'language' => 'en', 'iso' => 'B-' . uniqid(), 'iso3' => 'B3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0', 'created_at' => now(), 'updated_at' => now()]);
        $this->acct = max((int) DB::table('users')->max('id'), (int) DB::table('admin_users')->max('id')) + 1000 + random_int(1, 500);
        DB::table('users')->insert(['id' => $this->acct, 'name' => 'BD-user', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_users')->insert(['id' => $this->acct, 'email' => 'bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BD-c', 'type' => 'country', 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            $this->disk()->delete($path);
        }
        parent::tearDown();
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('admin.upload.disk'));
    }

    /** a banner of this country whose image is a real file on the upload disk */
    private function banner(): array
    {
        $path = 'banners/country-del-' . uniqid() . '.webp';
        $this->disk()->put($path, 'image-bytes');
        $this->files[] = $path;
        $id = DB::table('home_carousels')->insertGetId(['img' => $path, 'type' => 'normal', 'input' => 0, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('banner_country')->insert(['home_carousel_id' => $id, 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $path];
    }

    private function request(int $banner, string $status, ?string $decidedAt): void
    {
        DB::table('superadmin_banner_requests')->insert([
            'user_id' => $this->acct, 'home_carousel_id' => $banner, 'coins_deducted' => 50, 'status' => $status, 'notes' => 'display_live', 'hours' => 5,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $this->country, 'decided_at' => $decidedAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function removeBanner(int $banner)
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($this->acct), 'admin');

        return app(CountryHomeCarouselController::class)->destroy((string) $banner);
    }

    public function test_a_banner_with_an_approved_request_and_a_running_display_keeps_row_and_file(): void
    {
        [$id, $path] = $this->banner();
        $this->request($id, 'approved', now()->toDateTimeString());
        DB::table('home_carousel_displays')->insert(['home_carousel_id' => $id, 'display_type' => 'live', 'duration' => 5, 'duration_unit' => 'hours', 'status' => 1, 'created_at' => now()]);

        $response = $this->removeBanner($id);

        $this->assertFalse($response->getData(true)['status']);
        $this->assertTrue(DB::table('home_carousels')->where('id', $id)->exists());
        $this->assertTrue($this->disk()->exists($path), 'the image of a banner that stays is still on the disk');
    }

    public function test_a_banner_with_a_paid_pending_request_keeps_row_and_file(): void
    {
        [$id, $path] = $this->banner();
        $this->request($id, 'pending', null);

        $response = $this->removeBanner($id);

        $this->assertFalse($response->getData(true)['status']);
        $this->assertTrue(DB::table('home_carousels')->where('id', $id)->exists());
        $this->assertTrue($this->disk()->exists($path));
    }

    public function test_a_banner_with_neither_is_deleted_and_its_file_removed(): void
    {
        [$id, $path] = $this->banner();

        $this->removeBanner($id);

        $this->assertFalse(DB::table('home_carousels')->where('id', $id)->exists());
        $this->assertFalse($this->disk()->exists($path));
    }
}
