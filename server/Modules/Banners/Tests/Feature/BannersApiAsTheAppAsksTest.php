<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\User;
use App\Support\BannerEventTargets;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Tests\TestCase;

/**
 * Every api of the banners feature, asked the way the app asks (a real request with the app's url and header), with the voice rooms,
 * the events and the countries absent and with a fake of each answering. What the app reads from the answer is pinned key by key.
 */
final class BannersApiAsTheAppAsksTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    private array $calls;

    private User $user;

    private string $bearer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->calls = $property->getValue();
        Cache::flush();
        $this->user = User::factory()->create();
        $this->bearer = 'Bearer ' . $this->user->createToken('qa')->plainTextToken;
    }

    /** the account is in this country (0 = none, the column's default); written straight to the row: saving the model revokes the tokens */
    private function inCountry(?int $id): void
    {
        DB::table('users')->where('id', $this->user->id)->update(['country_id' => $id ?? 0]);
    }

    private function app(string $uri, array $headers = []): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        return $this->getJson($uri, $headers + ['Authorization' => $this->bearer]);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->calls);
        $this->restoreTheHomeTabs();
        Cache::flush();
        \App\Services\AppFeatureService::forgetStatus('banners_splash');
        parent::tearDown();
    }

    private function without(string ...$names): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        // from what is registered now, not from the snapshot: a fake put in by an earlier helper must survive the next one
        $property->setValue(null, array_diff_key($property->getValue(), array_flip($names)));
    }

    private function carousel(array $attributes, string $placement = 'qa_strip_b'): HomeCarousel
    {
        $banner = HomeCarousel::create(array_merge(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal'], $attributes));
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => $placement, 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);

        return $banner;
    }

    private function served(string $query = 'display_at=qa_strip_b'): array
    {
        return collect($this->app('/api/home_carousels?' . $query)->assertOk()->json('data'))->keyBy('id')->all();
    }

    private function fakeEvents(): void
    {
        $this->without('event_spotlight.previous_winner_card');
        // the kinds are announced by the feature that owns their pages: these are two of a made-up one
        BannerEventTargets::announce('qa_pair', 'qa', 'QA pair', pair: true);
        BannerEventTargets::announce('qa_own', 'qa', 'QA own link', url: BannerEventTargets::OWN_URL);
        FeatureCalls::register('event_spotlight.previous_winner_card', $this->calls['event_spotlight.previous_winner_card']['owner'] ?? 'qa', fn (string $type) => ['avatars/a.jpg', 'avatars/b.jpg', 'Lina', 'Omar']);
    }

    public function test_the_carousel_keys_the_app_reads_with_the_events_answering(): void
    {
        $this->fakeEvents();
        $cp = $this->carousel(['type' => 'event', 'event_type' => 'qa_pair']);
        $link = $this->carousel(['type' => 'link', 'url' => 'https://example.test/x']);

        $served = $this->served();

        foreach (['id', 'img', 'type', 'url', 'avatar', 'event_type'] as $key) {
            $this->assertArrayHasKey($key, $served[$link->id], $key);
        }
        $this->assertArrayNotHasKey('owner_id', $served[$link->id], 'the answer carries no owner: the column is gone');
        $this->assertArrayNotHasKey('owner_id', $served[$cp->id]);
        $this->assertSame('https://example.test/x', $served[$link->id]['url']);

        $this->assertSame('Lina', $served[$cp->id]['cp_winner_name_one']);
        $this->assertSame('Omar', $served[$cp->id]['cp_winner_name_two']);
        $this->assertSame('avatars/b.jpg', $served[$cp->id]['cp_avatar_two']);
        $this->assertSame('avatars/a.jpg', $served[$cp->id]['avatar']);
    }

    public function test_the_same_request_with_the_events_not_installed(): void
    {
        $this->without('event_spotlight.previous_winner_card');
        $event = $this->carousel(['type' => 'event', 'event_type' => 'qa_pair']);
        $plain = $this->carousel(['type' => 'normal']);
        $link = $this->carousel(['type' => 'link', 'url' => 'javascript:alert(1)']);

        $served = $this->served();

        $this->assertArrayNotHasKey($event->id, $served);
        $this->assertSame('avatars/g0lEsx7Joe.jpg', $served[$plain->id]['avatar'], 'the default avatar the app expects');
        $this->assertSame('', $served[$link->id]['url'], 'an unsafe link is served as no link');
    }

    public function test_a_banner_kept_for_countries_names_them_when_the_countries_answer_and_is_still_served_when_they_do_not(): void
    {
        $this->without('countries.names', 'countries.enabled');
        FeatureCalls::register('countries.names', 'qa', fn (array $ids) => collect($ids)->mapWithKeys(fn ($id) => [$id => ['name' => 'Country ' . $id, 'flag' => 'f.svg']])->all());
        $this->inCountry(910001);
        $banner = $this->carousel(['type' => 'normal'], 'qa_strip_a');
        $banner->setCountries([910001, 910002]);
        $other = $this->carousel(['type' => 'normal'], 'qa_strip_a');
        $other->setCountries([910003]);

        $served = $this->served('display_at=qa_strip_a');

        $this->assertSame([$banner->id], array_keys($served), 'the banner of another country is not served');
        $this->assertSame([['id' => 910001, 'name' => 'Country 910001', 'flag' => 'f.svg'], ['id' => 910002, 'name' => 'Country 910002', 'flag' => 'f.svg']], $served[$banner->id]['countries']);
        $this->assertArrayNotHasKey('display_country', $served[$banner->id], 'the fixed place flags are gone from the answer');

        Cache::flush();
        $this->without('countries.names', 'countries.enabled');
        $served = $this->served('display_at=qa_strip_a');

        $this->assertSame([$banner->id], array_keys($served), 'the banner is still served, by the ids it keeps');
        $this->assertSame([], $served[$banner->id]['countries'], 'and names no country nobody can name');
    }

    public function test_the_places_that_are_gone_serve_nothing(): void
    {
        $mine = $this->carousel(['type' => 'normal'], 'qa_strip_a');
        $mine->setCountries([910001]);
        $this->inCountry(910001);

        foreach (['home_top', 'home_middle', 'discover', 'country'] as $gone) {
            $this->assertSame([], array_keys($this->served('display_at=' . $gone)), $gone . ' is a place nobody announces');
        }
        $this->assertSame([$mine->id], array_keys($this->served('display_at=qa_strip_a')), 'the place that is announced serves it to its country');
        $this->assertSame([$mine->id], array_keys($this->served('display_at=qa_strip_a&type=link&category=charge_event&country_id=910001')), 'type, category and country_id are not questions of this API: they filter nothing');
    }

    public function test_a_place_nobody_announces_makes_one_cache_key_whatever_it_is_called(): void
    {
        $keys = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\CacheMissed::class, function ($e) use (&$keys) {
            if (str_starts_with($e->key, 'home_carousels_') && $e->key !== 'home_carousels_ver') {
                $keys[$e->key] = true;
            }
        });

        foreach (['gone_a', 'gone_b', str_repeat('x', 300), 'home_top'] as $gone) {
            $this->assertSame([], array_keys($this->served('display_at=' . $gone)));
        }
        $this->assertCount(1, $keys, 'four unknown places, one key: a caller cannot fill the cache with keys of its own making');

        $this->served('display_at=qa_strip_a');
        $this->assertCount(2, $keys, 'a place that is announced has its own key');

        // "0" is no place at all (the query reads it as "asked for none"): it shares the key of the request that names no place
        Cache::flush();
        $keys = [];
        $this->served('');
        $this->served('display_at=0');
        $this->served('display_at=');
        $this->assertCount(1, $keys, 'a missing, an empty and a "0" display_at are one key');
    }

    public function test_a_banner_kept_for_a_country_is_not_shown_in_any_place_to_the_others(): void
    {
        $everyone = $this->carousel(['type' => 'normal']);
        $kept = $this->carousel(['type' => 'normal']);
        $kept->setCountries([910003]);
        $this->inCountry(910001);

        $this->assertSame([$everyone->id], array_keys($this->served()), 'another country sees no banner of a country that is not its own');

        $this->inCountry(910003);
        Cache::flush();
        $served = $this->served();
        $this->assertContains($kept->id, array_keys($served));
        $this->assertContains($everyone->id, array_keys($served));

        $this->inCountry(null);
        Cache::flush();
        $this->assertSame([$everyone->id], array_keys($this->served()));
    }

    /** a banner shown in $place with the end, duration and status given (written straight: the model works the end out of the duration) */
    private function shownIn(string $place, ?string $end, int $duration, int $status = 1): HomeCarousel
    {
        $banner = HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
        DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $banner->id, 'display_type' => $place, 'end_at' => $end, 'duration' => $duration, 'duration_unit' => 'hours',
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $banner;
    }

    public function test_a_place_serves_the_banners_that_are_running_in_it_and_those_with_no_end_and_not_the_ended_the_off_or_those_of_another_place(): void
    {
        $running = $this->shownIn('qa_strip_b', now()->addHour()->format('Y-m-d H:i:s'), 1);
        $noEnd = $this->shownIn('qa_strip_b', null, 5);
        $lifetime = $this->shownIn('qa_strip_b', null, 0);
        $ended = $this->shownIn('qa_strip_b', now()->subHour()->format('Y-m-d H:i:s'), 3);
        $off = $this->shownIn('qa_strip_b', now()->addHour()->format('Y-m-d H:i:s'), 1, 0);
        $elsewhere = $this->shownIn('qa_strip_a', now()->addHour()->format('Y-m-d H:i:s'), 1);

        $served = array_keys($this->served('display_at=qa_strip_b'));

        $this->assertEqualsCanonicalizing([$running->id, $noEnd->id, $lifetime->id], $served, 'running, with no end and lifetime are served; ended, switched off and another place are not');
        $this->assertNotContains($elsewhere->id, $served);
        $this->assertContains($elsewhere->id, array_keys($this->served('display_at=qa_strip_a')), 'and the other place serves its own');
    }

    public function test_a_banner_whose_time_ran_out_is_not_served_even_when_it_was_asked_for_in_its_own_place(): void
    {
        $ended = $this->shownIn('qa_strip_b', now()->subMinute()->format('Y-m-d H:i:s'), 3);

        $this->assertNotContains($ended->id, array_keys($this->served('display_at=qa_strip_b')));
    }

    public function test_the_header_the_app_sends_updates_the_notification_id(): void
    {
        $this->app('/api/home_carousels?display_at=qa_strip_a', ['x-notification-id' => 'qa-token-1'])->assertOk();

        $this->assertSame('qa-token-1', $this->user->fresh()->notification_id);
    }

    public function test_a_guest_gets_401_on_both(): void
    {
        $this->getJson('/api/home_carousels')->assertStatus(401);
        $this->getJson('/api/banners')->assertStatus(401);
    }

    public function test_the_opening_banner_keys_the_app_reads_and_it_does_not_repeat_until_all_were_seen(): void
    {
        Banner::query()->delete();
        $this->fakeEvents();
        $a = Banner::create(['title' => 'A', 'button_text' => 'Go', 'image_url' => 'banners/a.webp', 'redirect_url' => 'https://example.test/a', 'is_active' => true, 'publish_at' => now()]);
        $b = Banner::create(['title' => 'B', 'image_url' => 'banners/b.webp', 'is_active' => true, 'publish_at' => now(), 'event_type' => 'qa_pair', 'is_event' => 1]);

        $first = $this->app('/api/banners')->assertOk()->json('data');
        $second = $this->app('/api/banners')->assertOk()->json('data');
        $third = $this->app('/api/banners')->assertOk()->json('data');

        $this->assertEqualsCanonicalizing([$a->id, $b->id], [$first['id'], $second['id']]);
        $this->assertContains($third['id'], [$a->id, $b->id], 'all seen: the list starts over');
        foreach ([$first, $second] as $row) {
            foreach (['id', 'title', 'button_text', 'image_url', 'redirect_url', 'publish_at', 'is_active', 'user_event_winner', 'user_event_winner_two', 'event_type'] as $key) {
                $this->assertArrayHasKey($key, $row, $key);
            }
        }
        $cp = $first['id'] === $b->id ? $first : $second;
        $this->assertSame('Lina', $cp['cp_winner_name_one']);
        $this->assertSame('Omar', $cp['cp_winner_name_two']);
        $this->assertSame('avatars/a.jpg', $cp['user_event_winner']);
    }

    public function test_the_opening_banner_with_the_events_absent_and_with_nothing_published(): void
    {
        Banner::query()->delete();
        $this->assertNull($this->app('/api/banners')->assertOk()->json('data'), 'nothing published: the app goes on to the home page');

        $this->without('event_spotlight.previous_winner_card');
        Banner::create(['title' => 'E', 'image_url' => 'banners/e.webp', 'is_active' => true, 'publish_at' => now(), 'event_type' => 'qa_pair', 'is_event' => 1]);
        $plain = Banner::create(['title' => 'P', 'image_url' => 'banners/p.webp', 'is_active' => true, 'publish_at' => now()]);

        $row = $this->app('/api/banners')->assertOk()->json('data');

        $this->assertSame($plain->id, $row['id']);
        $this->assertSame('avatars/g0lEsx7Joe.jpg', $row['user_event_winner']);
        $this->assertArrayNotHasKey('cp_winner_name_one', $row);
    }

    public function test_the_opening_banner_is_not_served_before_its_publish_time_or_after_its_expiry(): void
    {
        Banner::query()->delete();
        Banner::create(['title' => 'future', 'image_url' => 'banners/f.webp', 'is_active' => true, 'publish_at' => now()->addDay()]);
        Banner::create(['title' => 'expired', 'image_url' => 'banners/x.webp', 'is_active' => true, 'publish_at' => now()->subDays(5), 'expire' => 2]);
        $this->assertNull($this->app('/api/banners')->assertOk()->json('data'));

        $open = Banner::create(['title' => 'forever', 'image_url' => 'banners/o.webp', 'is_active' => true, 'publish_at' => now()->subDays(5), 'expire' => 0]);
        $running = Banner::create(['title' => 'running', 'image_url' => 'banners/r.webp', 'is_active' => true, 'publish_at' => now()->subDay(), 'expire' => 3]);

        $first = $this->app('/api/banners')->assertOk()->json('data.id');
        $second = $this->app('/api/banners')->assertOk()->json('data.id');

        $this->assertEqualsCanonicalizing([$open->id, $running->id], [$first, $second]);
    }

    public function test_the_page_of_an_event_banner_is_served_only_when_it_is_http_or_https(): void
    {
        BannerEventTargets::announce('qa_built', 'qa', 'QA built link', url: fn (object $banner): ?string => $banner->qa_link);
        foreach (['https://example.test/event' => 'https://example.test/event', 'javascript:alert(1)' => '', 'intent://x#Intent;end' => '', '/relative/path' => ''] as $stored => $served) {
            $banner = new HomeCarousel(['img' => 'a', 'type' => 'event', 'event_type' => 'qa_built']);
            $banner->setAttribute('qa_link', $stored);

            $this->assertSame($served, (new \Modules\Banners\Http\Resources\HomeCarouselResource($banner))->toArray(request())['url'], $stored);
        }
    }

    public function test_a_banner_of_a_kind_nobody_announces_is_still_served_with_no_link(): void
    {
        $this->fakeEvents();
        $kept = $this->carousel(['type' => 'event', 'event_type' => 'qa_gone', 'url' => 'https://example.test/typed']);
        $own = $this->carousel(['type' => 'event', 'event_type' => 'qa_own', 'url' => 'https://example.test/typed']);

        $served = $this->served();

        $this->assertArrayHasKey($kept->id, $served, 'the banner stays');
        $this->assertSame('', $served[$kept->id]['url'], 'a kind whose feature is gone has no link, and the typed link is not used for it');
        $this->assertArrayNotHasKey('cp_winner_name_one', $served[$kept->id]);
        $this->assertSame('https://example.test/typed', $served[$own->id]['url'], 'a kind that says its link is the typed one gets it');
    }

    public function test_a_closed_switch_closes_both_apis(): void
    {
        DB::table('app_features')->where('slug', 'banners_splash')->update(['status' => 0]);
        \App\Services\AppFeatureService::forgetStatus('banners_splash');

        $this->app('/api/home_carousels')->assertStatus(404);
        $this->app('/api/banners')->assertStatus(404);
    }
}
