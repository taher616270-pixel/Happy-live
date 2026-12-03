<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Http\Resources\BannerResource;
use Modules\Banners\Http\Resources\HomeCarouselResource;
use Modules\Banners\Services\BannerLinks;
use Tests\TestCase;

/** What the app opens from a banner is http or https only: anything else saved by mistake or by hand is served as no link. */
final class BannerLinksAreSafeTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function links(): array
    {
        return [
            'https' => ['https://example.com/promo?a=1', 'https://example.com/promo?a=1'],
            'http, spaces around' => ['  http://example.com ', 'http://example.com'],
            'javascript' => ['javascript:alert(1)', ''],
            'intent' => ['intent://scan/#Intent;scheme=zxing;end', ''],
            'file' => ['file:///etc/passwd', ''],
            'data' => ['data:text/html;base64,PHNjcmlwdD4=', ''],
            'protocol relative' => ['//evil.example', ''],
            'empty' => ['', ''],
        ];
    }

    /** @dataProvider links */
    public function test_the_carousel_link_the_app_receives(string $stored, string $served): void
    {
        $item = new HomeCarousel(['type' => 'link', 'url' => $stored, 'img' => 'x.webp']);

        $out = (new HomeCarouselResource($item))->toArray(Request::create('/'));

        $this->assertSame($served, $out['url']);
    }

    /** @dataProvider links */
    public function test_the_opening_banner_link_the_app_receives(string $stored, string $served): void
    {
        $item = new Banner(['redirect_url' => $stored, 'is_active' => 1]);

        $out = (new BannerResource($item))->toArray(Request::create('/'));

        $this->assertSame($served, $out['redirect_url']);
        $this->assertSame($served, BannerLinks::safeUrl($stored));
    }

    public function test_a_banner_with_no_link_keeps_its_null(): void
    {
        $out = (new BannerResource(new Banner(['redirect_url' => null, 'is_active' => 1])))->toArray(Request::create('/'));

        $this->assertNull($out['redirect_url']);
    }
}
