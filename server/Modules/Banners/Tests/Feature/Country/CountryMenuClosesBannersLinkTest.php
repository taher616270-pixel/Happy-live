<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Country;

use App\Admin\Menu\PortalMenu;
use App\Models\Admin;
use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The country portal draws the banners link from this feature's own 'portal.menu' slot. While banners_splash is closed the link (and the
 * group around it) must not be drawn: it would lead to a 404. The uris that close come from the banners feature's own feature.json.
 */
final class CountryMenuClosesBannersLinkTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $id = DB::table('admin_users')->insertGetId(['email' => 'cm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'CM-admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    protected function tearDown(): void
    {
        $this->switchBanners(1);
        parent::tearDown();
    }

    private function switchBanners(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'banners_splash'], ['name' => 'banners_splash', 'status' => $status]);
        Cache::flush();
    }

    /** @return list<string> */
    private function countryUris(): array
    {
        $uris = [];
        foreach (app(PortalMenu::class)->items('country') as $item) {
            $uris[] = $item['uri'];
            foreach ($item['children'] ?? [] as $child) {
                $uris[] = $child['uri'];
            }
        }

        return $uris;
    }

    public function test_the_banners_link_is_drawn_while_the_feature_is_open(): void
    {
        $this->switchBanners(1);

        $this->assertContains('/home-carousel', $this->countryUris());
    }

    public function test_the_banners_link_and_its_group_disappear_while_the_feature_is_closed(): void
    {
        $this->switchBanners(0);

        $uris = $this->countryUris();

        $this->assertNotContains('/home-carousel', $uris);
        $titles = array_column(app(PortalMenu::class)->items('country'), 'title');
        $this->assertNotContains('Banners & Splash', $titles);
        $this->assertNotEmpty($uris, 'the other links of the menu stay (this feature names none of them)');
    }
}
