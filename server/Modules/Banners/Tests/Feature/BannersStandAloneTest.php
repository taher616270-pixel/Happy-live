<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Modules\Events\Providers\EventsServiceProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Http\Controllers\BannerController;
use Modules\Banners\Http\Controllers\HomeCarouselController;
use Modules\Banners\Services\BannerLinks;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Owner 2026-10-21: a feature stands alone. Banners names no class of the events feature: an event banner needs the events feature's
 * FeatureCalls 'event_spotlight.previous_winner_card'. With that feature not installed there is no choice in the panel and no card in the API: no trace.
 */
final class BannersStandAloneTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->openTheHomeTabs();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        EventsServiceProvider::registerFeatureCalls();
        $this->restoreTheHomeTabs();
        Cache::flush();
        parent::tearDown();
    }

    private function withoutEvents(): void
    {
        FeatureCalls::flush();
    }

    private function carousel(array $attributes): HomeCarousel
    {
        $banner = HomeCarousel::create(array_merge(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal'], $attributes));
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);

        return $banner;
    }

    /** the ids of what GET api/home_carousels?display_at=qa_strip_a serves to this user */
    private function served(User $viewer, string $displayAt = 'qa_strip_a'): array
    {
        $this->actingAs($viewer);
        $response = app(HomeCarouselController::class)->index(Request::create('/api/home_carousels', 'GET', ['display_at' => $displayAt]));

        return collect($response->getData(true)['data'] ?? [])->keyBy('id')->all();
    }

    public function test_without_the_events_feature_no_event_banner_is_served(): void
    {
        $event = $this->carousel(['type' => 'event', 'event_type' => 'qa_kind']);
        $plain = $this->carousel(['type' => 'link', 'url' => 'https://example.test']);
        $this->withoutEvents();

        $this->assertFalse(BannerLinks::eventsAvailable());
        $served = $this->served(User::factory()->create());

        $this->assertArrayNotHasKey($event->id, $served);
        $this->assertArrayHasKey($plain->id, $served);
    }

    public function test_the_opening_banner_of_an_event_is_not_served_without_the_events_feature(): void
    {
        $viewer = User::factory()->create();
        Banner::query()->delete();
        $event = Banner::create(['image_url' => 'banners/e.webp', 'is_active' => true, 'publish_at' => now(), 'event_type' => 'qa_kind', 'is_event' => 1]);
        $this->withoutEvents();

        $this->actingAs($viewer);
        $data = app(BannerController::class)->index2()->getData(true)['data'];

        $this->assertNull($data, 'the only published banner shows an event nobody can open');

        $plain = Banner::create(['image_url' => 'banners/p.webp', 'is_active' => true, 'publish_at' => now()]);
        $data = app(BannerController::class)->index2()->getData(true)['data'];

        $this->assertSame($plain->id, $data['id']);
        $this->assertNotSame($event->id, $data['id']);
    }

}
