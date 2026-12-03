<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Modules\Banners\Support\Placements;
use Tests\TestCase;

/**
 * The banners know no room and no live broadcast (owner 2026-11-06): no place for a banner inside a room, no banner type that opens a room, no room card in the
 * answer, no call to a rooms feature and no word of it in the strings. The rows an earlier server saved for them are the migrations' to
 * deal with, not this feature's code.
 */
final class BannersKnowsNoRoomTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
    }

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    public function test_no_file_of_the_banners_names_a_room_a_pk_or_a_seat(): void
    {
        $hits = [];
        $root = base_path('Modules/Banners');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Tests|Replays|Migrations|public)/|/signature\.json$|/Database/migrations\.inventory\.json$|/CHANGELOG\.md$#', $path)) {
                continue;
            }
            $text = (string) file_get_contents($path);
            // a migration that already ran on live servers is listed by its file name, and a name cannot change
            $text = preg_replace('/\d{4}_\d\d_\d\d_\d+_\w+\.php/', '', $text);
            $text = str_replace('voice-room/', '', $text);
            if (preg_match_all('/(?<![a-z])rooms?(?![a-z])|in_room|pk_event|(?<![a-z])pk(?![a-z])|غرف|(?<![a-z])seats?(?![a-z])|(?<![a-z])live(?![a-z])|party|بث|حفلة/iu', $text, $m)) {
                $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the banners' files:\n" . implode("\n", $hits));
    }

    public function test_the_places_a_banner_can_show_in_are_the_announced_ones_and_no_class_names_one(): void
    {
        $this->assertSame(['qa_strip_a', 'qa_strip_b'], Placements::ids());
        $this->assertArrayNotHasKey('in_room', Placements::labels());
        $this->assertFalse((new \ReflectionClass(Placements::class))->hasConstant('ALL'), 'no fixed list of places');
    }

    public function test_the_banner_model_has_no_room_placement_and_no_owner_relation(): void
    {
        $this->assertFalse(method_exists(\Modules\Banners\Entities\HomeCarousel::class, 'displayInRoom'));
        $this->assertFalse(method_exists(\Modules\Banners\Entities\HomeCarousel::class, 'displayLive'));
        $this->assertFalse(method_exists(\Modules\Banners\Entities\HomeCarousel::class, 'user'));
    }

    public function test_the_places_offered_never_include_the_room_ones(): void
    {
        $this->assertNotContains('room', Placements::ids());
        $this->assertArrayNotHasKey('room', Placements::labels());
    }

    public function test_a_banner_an_old_server_saved_for_the_in_room_place_is_served_nowhere(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        $banner = HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'link', 'url' => 'https://example.test/r']);
        HomeCarouselDisplay::create(['home_carousel_id' => $banner->id, 'display_type' => 'in_room', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $bearer = 'Bearer ' . User::factory()->create()->createToken('qa')->plainTextToken;

        foreach (['discover', 'qa_strip_a', 'in_room'] as $place) {
            $this->app['auth']->forgetGuards();
            $ids = collect($this->getJson('/api/home_carousels?display_at=' . $place, ['Authorization' => $bearer])->assertOk()->json('data'))->pluck('id')->all();
            $this->assertNotContains($banner->id, $ids, $place);
        }
        Cache::flush();
    }

    public function test_the_request_with_no_place_and_no_country_serves_the_banners_of_an_offered_place_only(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        $only = HomeCarousel::create(['img' => 'banners/qa-only.webp', 'enable' => 1, 'type' => 'link', 'url' => 'https://example.test/a']);
        HomeCarouselDisplay::create(['home_carousel_id' => $only->id, 'display_type' => 'in_room', 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        $both = HomeCarousel::create(['img' => 'banners/qa-both.webp', 'enable' => 1, 'type' => 'link', 'url' => 'https://example.test/b']);
        foreach (['in_room', 'qa_strip_a'] as $place) {
            HomeCarouselDisplay::create(['home_carousel_id' => $both->id, 'display_type' => $place, 'duration' => 0, 'duration_unit' => 'lifetime', 'status' => 1]);
        }
        $bearer = 'Bearer ' . User::factory()->create()->createToken('qa')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $ids = collect($this->getJson('/api/home_carousels', ['Authorization' => $bearer])->assertOk()->json('data'))->pluck('id')->all();

        $this->assertNotContains($only->id, $ids, 'a banner kept only for the in-room place');
        $this->assertContains($both->id, $ids, 'a banner with a place this feature offers');
        Cache::flush();
    }
}
