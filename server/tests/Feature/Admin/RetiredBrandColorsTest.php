<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\SettingsController;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The colour-set pick, the brand colours and the three surfaces' colour, ramp or picture (app_palette, brand_*, region_*) are gone from App
 * Appearance: the app's colours are Settings > App colors only. The screen does not offer them, the save does not store them, and
 * app-check does not answer them.
 */
class RetiredBrandColorsTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private const OLD_ROWS = [
        'app_palette' => 'violet_night', 'brand_primary' => '#112233', 'brand_background' => '#223344', 'brand_card' => '#334455',
        'brand_header_bg' => '#445566', 'brand_nav_bg' => '#556677', 'brand_ink' => '#667788', 'brand_border' => '#778899',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->logInPanelAdministrator();
    }

    private function stored(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? null : (string) $value;
    }

    private function save(array $post): void
    {
        $request = Request::create('/admin/app-config/update', 'POST', $post);
        app()->instance('request', $request);
        (new SettingsController())->updateAppConfig($request);
    }

    private function appCheck(): array
    {
        Cache::flush();

        return $this->postJson('api/config/app-check', ['OS' => 'Android', 'version' => 50, 'version_name' => '1.0.50'])->assertOk()->json();
    }

    public function test_the_retired_keys_are_not_stored_by_the_save(): void
    {
        $this->save(self::OLD_ROWS + ['region_body_type' => 'gradient', 'region_header_colors' => ['#112233'], 'remove_region_nav_image' => '1', 'brand_region_body' => '{"type":"color"}']);

        foreach ([...array_keys(self::OLD_ROWS), 'region_body_type', 'region_header_colors', 'remove_region_nav_image', 'brand_region_body'] as $key) {
            $this->assertNull($this->stored($key), $key);
        }
    }

    public function test_the_page_offers_none_of_them(): void
    {
        $html = view('admin.settings.app', ['settings' => collect(self::OLD_ROWS)])->render();

        foreach (['name="app_palette"', 'name="brand_primary"', 'name="brand_background"', 'name="brand_card"', 'name="brand_ink"', 'name="brand_border"', 'name="region_', 'pnl-palette', 'data-region'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, $gone);
        }
    }

    public function test_app_check_does_not_answer_them_even_when_old_rows_are_stored(): void
    {
        $service = new SettingsService();
        foreach (self::OLD_ROWS as $key => $value) {
            $service->set($key, $value);
        }

        $answer = $this->appCheck();

        foreach (['app_palette', 'brand_colors', 'brand_regions'] as $gone) {
            $this->assertArrayNotHasKey($gone, $answer, $gone);
        }
    }
}
