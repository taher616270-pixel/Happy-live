<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Features\FeatureScreens;
use App\Models\AppFeature;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * With the banners feature closed (or removed) no panel may draw a link to a banner screen: it would lead to a 404. What closes a link
 * is FeatureScreens::closedFeatureForUri(), which reads the screens the banners feature itself declares in feature.json
 * (panel_screens / guard_paths). So this test needs no other feature: it asks about the banner screens' own uris. The check that the
 * country portal menu leaves the link out belongs to admin_positions, which draws that menu.
 */
final class BannersMenuClosesWithTheFeatureTest extends TestCase
{
    private const URIS = [
        '/home-carousel',
        '/home-carousel/history',
        '/home-carousel/5/edit',
        '/home_carousels',
        '/banners',
        '/home-carousel-display-toggle',
    ];

    /** @return array<string, ?string> uri => the closed feature that owns it (null: nothing closes it) */
    private function closedBy(): array
    {
        $screens = app(FeatureScreens::class);
        $out = [];
        foreach (self::URIS as $uri) {
            $out[$uri] = $screens->closedFeatureForUri($uri);
        }

        return $out;
    }

    private function switch(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'banners_splash'], ['name' => 'banners_splash', 'status' => $status]);
        Cache::flush();
    }

    public function test_the_banner_screens_are_reachable_while_the_feature_is_open(): void
    {
        $this->switch(1);

        $this->assertSame(array_fill_keys(self::URIS, null), $this->closedBy());
    }

    public function test_every_banner_screen_is_closed_by_banners_splash_while_the_feature_is_closed(): void
    {
        $this->switch(0);

        try {
            $this->assertSame(array_fill_keys(self::URIS, 'banners_splash'), $this->closedBy());
        } finally {
            $this->switch(1);
        }
    }

    public function test_closing_the_banners_closes_only_the_banner_screens_and_a_query_string_does_not_open_them(): void
    {
        $this->switch(0);

        try {
            $screens = app(FeatureScreens::class);
            // other screens of the panel stay where they were: a closed banners feature takes away its own links and nothing else
            foreach (['/users', '/', '/home', '#', 'https://example.com/home-carousel'] as $other) {
                $this->assertNull($screens->closedFeatureForUri($other), "$other is not a banner screen");
            }
            $this->assertSame('banners_splash', $screens->closedFeatureForUri('/home-carousel?page=2'));
            $this->assertSame('banners_splash', $screens->closedFeatureForUri('/home-carousel#top'));
        } finally {
            $this->switch(1);
        }
    }
}
