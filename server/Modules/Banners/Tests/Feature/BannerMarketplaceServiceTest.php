<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Contracts\BannerMarketplace;
use Modules\Banners\Entities\BannerCountry;
use Modules\Banners\Entities\BannerRequest;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Tests\TestCase;

/**
 * What the country portal asks of the banners feature: the country filters now read banner_country (the ids this feature keeps), and the
 * booking (showInCountry), the request rows (file) list answer as they did.
 * No coin moves in this service: the caller pays inside its own transaction.
 */
final class BannerMarketplaceServiceTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    private BannerMarketplace $market;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->openTheHomeTabs();
        Cache::flush();
        $this->market = app(BannerMarketplace::class);
        $this->assertTrue($this->market->available());
    }

    private function banner(array $countries = [], string $placement = 'qa_strip_a'): HomeCarousel
    {
        $banner = HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $placement, 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $banner->setCountries($countries);

        return $banner;
    }

    private function plain(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
    }

    private function requester(): int
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'mk-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'MK', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('users')->where('id', $id)->exists()) {
            DB::table('users')->insert(['id' => $id, 'name' => 'MK-FK', 'email' => 'mk-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_the_country_filters_count_the_banners_of_that_country_and_see_the_shared_ones(): void
    {
        $mine = $this->banner([910001]);
        $shared = $this->banner([910001, 910002]);
        $other = $this->banner([910002]);
        $none = $this->banner([]);
        $ids = [$mine->id, $shared->id, $other->id, $none->id, $mine->id];

        $this->assertSame(['found' => 2, 'shared' => true], $this->market->countryScope(910001, $ids));
        $this->assertSame(['found' => 1, 'shared' => false], $this->market->countryScope(910001, [$mine->id, $none->id]));
        $this->assertSame(['found' => 1, 'shared' => true], $this->market->countryScope(910001, [$mine->id, $other->id]));
        $this->assertSame(['found' => 0, 'shared' => false], $this->market->countryScope(910009, [$none->id]));

        $query = HomeCarousel::query()->whereIn('id', $ids);
        $this->market->scopeToCountry($query, 910001);
        $this->assertEqualsCanonicalizing([$mine->id, $shared->id], $query->pluck('id')->all());
    }

    public function test_booking_a_banner_in_a_country_writes_the_placement_and_the_country_once(): void
    {
        $banner = $this->plain();

        $this->market->showInCountry($banner, 910001, 3, 2);
        $this->market->showInCountry($banner, 910001, 5, 1);

        $this->assertSame(1, BannerCountry::where('home_carousel_id', $banner->id)->where('country_id', 910001)->count(), 'one row for the pair, however often it is booked');
        $display = HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->get();
        $this->assertCount(1, $display);
        $this->assertSame('hours', $display[0]->duration_unit);
        $this->assertSame(5, (int) $display[0]->duration);
        $this->assertEqualsWithDelta(now()->addHours(5)->timestamp, \Illuminate\Support\Carbon::parse($display[0]->end_at)->timestamp, 5);

        $this->market->showInCountry($banner, 910002, 2, 3);
        // a second country has the banner too, but the booking is the first country's: it is not rewritten from the second country
        $this->assertSame('hours', HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->value('duration_unit'));
        // and the first country, which booked it, still changes its own booking after the second was added
        $this->market->showInCountry($banner->fresh(), 910001, 2, 3);
        $this->assertSame('months', HomeCarouselDisplay::where('home_carousel_id', $banner->id)->where('display_type', 'qa_strip_a')->value('duration_unit'));
        $this->assertSame([910001, 910002], $banner->fresh()->country_ids);
    }

    public function test_filing_a_request_writes_the_row_and_moves_no_coin(): void
    {
        $plain = $this->plain();
        $requester = $this->requester();
        $coins = fn () => json_encode(array_map(fn ($t) => DB::select('CHECKSUM TABLE `' . $t . '`')[0]->Checksum, ['users', 'admin_users']));
        $before = $coins();

        $id = $this->market->file($plain->id, $requester, 'MK', 'display_qa_strip_a', 3, 120, 'country', 77);

        $this->assertSame($before, $coins(), 'the caller pays, not this service');
        $row = BannerRequest::findOrFail($id);
        $this->assertSame([$requester, $plain->id, 120, 'pending', 'display_qa_strip_a', 3, 1, 'country', 77], [(int) $row->user_id, (int) $row->home_carousel_id, (int) $row->coins_deducted, $row->status, $row->notes, (int) $row->hours, (int) $row->paid_round, $row->payer_type, (int) $row->payer_id]);
    }

}
