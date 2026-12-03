<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Country;

use App\Admin\Support\PanelSlots;
use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The «Banners & Splash» row of the country portal's sidebar is the banners feature's own (`portal.menu` slot, portal `country`): the positions feature, which draws
 * that sidebar, does not name it. The row is the one link of the screen the banners declare (`country-home-carousel`), it has no anchor (the portal's rewards row anchors on its title), it asks the permission the screen asks and it is not offered while the feature is closed (CountryMenuClosesBannersLinkTest draws the sidebar itself).
 */
final class BannersDrawTheirOwnCountryMenuRowTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'country/banners_splash';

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

    /** @return array<string, mixed> */
    private function slot(): array
    {
        $slot = PanelSlots::get('portal.menu', self::KEY);
        $this->assertNotNull($slot, 'the banners register no row of their own in the sidebar of the country portal');

        return $slot;
    }

    public function test_the_row_is_registered_by_the_banners_for_the_country_portal(): void
    {
        $this->switchBanners(1);
        $slot = $this->slot();

        $this->assertSame('country', $slot['portal']);
        $this->assertSame('Banners & Splash', $slot['item']['title']);
        $this->assertNull($slot['item']['permission'], 'the group itself asks nothing: its link does');
        $this->assertSame([['uri' => '/home-carousel', 'icon' => '🎠', 'title' => 'HomeCarousel', 'permission' => 'banner']], $slot['item']['children']);
    }

    public function test_the_row_has_the_order_it_always_had_and_names_no_other_feature_s_row(): void
    {
        $slot = $this->slot();

        $this->assertSame(5, $slot['order']);
        $this->assertArrayNotHasKey('after', $slot, 'no anchor on a row of another feature');
    }

    public function test_the_link_goes_to_the_screen_the_banners_declare_and_the_permission_is_theirs(): void
    {
        $slot = $this->slot();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true, 512, JSON_THROW_ON_ERROR);
        $screen = collect($manifest['slots']['panel_screens'])->firstWhere('id', 'country-home-carousel');
        $permissions = array_column($manifest['slots']['panel_permissions'], 'key');

        $this->assertSame('home-carousel', $screen['portals']['country'][0][1]);
        $this->assertSame('/' . $screen['portals']['country'][0][1], $slot['item']['children'][0]['uri']);
        $this->assertContains('browse-' . $slot['item']['children'][0]['permission'], $permissions, 'the permission slug the link asks is one of the banners');
    }

    public function test_the_row_is_not_drawn_while_the_feature_is_closed_and_is_drawn_when_it_opens(): void
    {
        $this->switchBanners(0);
        $this->assertArrayNotHasKey(self::KEY, PanelSlots::all('portal.menu'));

        $this->switchBanners(1);
        $this->assertArrayHasKey(self::KEY, PanelSlots::all('portal.menu'));
    }
}
