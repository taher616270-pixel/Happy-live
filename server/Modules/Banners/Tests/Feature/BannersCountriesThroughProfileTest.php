<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Http\Controllers\HomeCarouselController;
use Modules\Banners\Services\BannerLinks;
use Modules\Banners\Support\Placements;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The countries of a banner are the profile feature's: banners keeps only the ids (banner_country) and asks FeatureCalls
 * 'countries.enabled' / 'countries.names' for the rest. Where that call is not answered the Country placement is not offered.
 */
final class BannersCountriesThroughProfileTest extends TestCase
{
    use DatabaseTransactions;
    use FillsRows;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('countries') || ! FeatureCalls::has('countries.names')) {
            $this->markTestSkipped('needs the countries of the profile feature');
        }
        $this->openTheHomeTabs();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        Cache::flush();
        parent::tearDown();
    }

    private function country(string $name): int
    {
        return $this->fillRow('countries', ['name' => $name, 'e_name' => $name, 'flag' => 'images/flags/qa.svg', 'status' => '1']);
    }

    private function countryBanner(array $countryIds): HomeCarousel
    {
        $banner = HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $banner->setCountries($countryIds);

        return $banner;
    }

    /** what the app gets for a place, as the account of one country asks (0 = an account with none) */
    private function served(array $query, int $accountCountry = 0): array
    {
        $this->actingAs(User::factory()->create(['country_id' => $accountCountry]));
        $response = app(HomeCarouselController::class)->index(Request::create('/api/home_carousels', 'GET', $query));

        return collect($response->getData(true)['data'] ?? [])->keyBy('id')->all();
    }

    public function test_a_country_banner_is_served_for_its_country_only_and_names_its_countries(): void
    {
        $egypt = $this->country('QA-Egypt');
        $peru = $this->country('QA-Peru');
        $banner = $this->countryBanner([$egypt]);

        $inEgypt = $this->served(['display_at' => 'qa_strip_a'], $egypt);
        $this->assertArrayHasKey($banner->id, $inEgypt);
        $this->assertSame([['id' => $egypt, 'name' => 'QA-Egypt', 'flag' => 'images/flags/qa.svg']], $inEgypt[$banner->id]['countries']);

        $this->assertArrayNotHasKey($banner->id, $this->served(['display_at' => 'qa_strip_a'], $peru));
    }

    public function test_the_countries_of_a_banner_are_replaced_not_piled_up(): void
    {
        [$a, $b] = [$this->country('QA-A'), $this->country('QA-B')];
        $banner = $this->countryBanner([$a, $b]);
        $this->assertEqualsCanonicalizing([$a, $b], $banner->country_ids);

        $banner->setCountries([$b]);
        $banner->addCountry($b);
        $banner->addCountry($a);

        $this->assertEqualsCanonicalizing([$a, $b], HomeCarousel::find($banner->id)->country_ids);
        $this->assertSame(2, DB::table('banner_country')->where('home_carousel_id', $banner->id)->count(), 'a country twice is one row');
        $this->assertTrue(HomeCarousel::shownInCountry($a)->whereKey($banner->id)->exists());
        $this->assertTrue(HomeCarousel::shownBeyondCountry($a)->whereKey($banner->id)->exists());
        $this->assertFalse(HomeCarousel::shownBeyondCountry($a)->whereKey($this->countryBanner([$a])->id)->exists());
    }

    public function test_a_country_the_countries_feature_does_not_know_is_not_named(): void
    {
        $known = $this->country('QA-Known');
        $banner = $this->countryBanner([$known, 999999991]);

        $served = $this->served(['display_at' => 'qa_strip_a'], $known);

        $this->assertSame([$known], array_column($served[$banner->id]['countries'], 'id'));
    }

    public function test_without_the_countries_there_is_no_country_picker_and_the_places_are_the_announced_ones(): void
    {
        $this->assertTrue(BannerLinks::countriesAvailable());

        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $saved = $calls->getValue();
        try {
            FeatureCalls::flush();
            $this->assertFalse(BannerLinks::countriesAvailable());
            $this->assertSame([], BannerLinks::countryOptions());
            $this->assertSame([], BannerLinks::countryCards([1]));
            $this->assertSame(['qa_strip_a', 'qa_strip_b'], array_keys(Placements::labels()), 'the announced places, countries or not');
        } finally {
            $calls->setValue(null, $saved);
        }
    }
}
