<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Entities\Banner;
use Modules\Banners\Entities\HomeCarousel;
use Modules\Banners\Entities\HomeCarouselDisplay;
use Tests\TestCase;

/**
 * The cleanup of 2026-10-21 folded the two copies of the display end_at arithmetic into one, took the placement setters and the dead
 * display_at column writes off HomeCarousel, and moved the splash "publish" switch out of a model hook that read the request. What the
 * rows and the API show must not have moved.
 */
final class BannerEntitiesBehaveAfterTheCleanupTest extends TestCase
{
    use DatabaseTransactions;

    private function carousel(): HomeCarousel
    {
        return HomeCarousel::create(['img' => 'banners/qa.webp', 'enable' => 1, 'type' => 'normal']);
    }

    private function at(mixed $stamp): string
    {
        return Carbon::parse($stamp)->format('Y-m-d H:i:s');
    }

    private function display(HomeCarousel $banner, array $attributes): HomeCarouselDisplay
    {
        return HomeCarouselDisplay::create(array_merge(['home_carousel_id' => $banner->id, 'display_type' => 'discover'], $attributes));
    }

    public function test_a_display_ends_after_its_duration_in_its_unit(): void
    {
        $start = Carbon::parse('2026-03-01 10:00:00');
        $banner = $this->carousel();

        $this->assertSame('2026-03-01 15:00:00', $this->at($this->display($banner, ['display_type' => 'qa_strip_a', 'duration' => 5, 'duration_unit' => 'hours', 'created_at' => $start->copy()])->end_at));
        $this->assertSame('2026-03-04 10:00:00', $this->at($this->display($banner, ['display_type' => 'qa_strip_a', 'duration' => 3, 'duration_unit' => 'days', 'created_at' => $start->copy()])->end_at));
        $this->assertSame('2026-05-01 10:00:00', $this->at($this->display($banner, ['display_type' => 'qa_strip_b', 'duration' => 2, 'duration_unit' => 'months', 'created_at' => $start->copy()])->end_at));
    }

    public function test_a_lifetime_display_has_no_end(): void
    {
        $this->assertNull($this->display($this->carousel(), ['display_type' => 'qa_strip_a', 'duration' => 0, 'duration_unit' => 'lifetime'])->end_at);
    }

    public function test_a_duration_posted_as_text_by_the_panel_form_is_a_number_of_days(): void
    {
        $start = Carbon::parse('2026-03-01 10:00:00');
        $display = $this->display($this->carousel(), ['display_type' => 'qa_strip_a', 'duration' => '3', 'duration_unit' => 'days', 'created_at' => $start->copy()]);

        $this->assertSame('2026-03-04 10:00:00', $this->at($display->end_at));
    }

    public function test_a_carousel_saved_without_a_duration_is_stored_with_0_on_a_fresh_install(): void
    {
        $banner = HomeCarousel::create(['img' => 'banners/no-duration.webp', 'type' => 'normal']);

        $this->assertSame(0, (int) DB::table('home_carousels')->where('id', $banner->id)->value('input'));
    }

    public function test_changing_the_duration_moves_the_end_and_changing_nothing_else_does_not(): void
    {
        $start = Carbon::parse('2026-03-01 10:00:00');
        $display = $this->display($this->carousel(), ['duration' => 5, 'duration_unit' => 'hours', 'created_at' => $start->copy()]);

        $display->update(['status' => 0]);
        $this->assertSame('2026-03-01 15:00:00', $this->at($display->fresh()->end_at));

        $display->update(['duration' => 2, 'duration_unit' => 'days']);
        $this->assertSame('2026-03-03 10:00:00', $this->at($display->fresh()->end_at));

        $display->update(['duration_unit' => 'lifetime']);
        $this->assertNull($display->fresh()->end_at);
    }

    public function test_the_placement_names_answer_from_the_displays_rows_and_display_at_is_stored_nowhere(): void
    {
        $banner = $this->carousel();
        $this->display($banner, ['display_type' => 'discover', 'duration' => 0, 'duration_unit' => 'lifetime']);
        $this->display($banner, ['display_type' => 'country', 'duration' => 0, 'duration_unit' => 'lifetime']);

        $fresh = HomeCarousel::find($banner->id);
        $this->assertNull($fresh->display_discover, 'the fixed place flags are gone: the places are the announced ones');
        $this->assertNull($fresh->display_country);
        $this->assertSame('discover,country', $fresh->display_at);

        $fresh->display_at = ['qa_strip_a'];
        $fresh->enable = 0;
        $fresh->save();

        $this->assertSame('discover,country', HomeCarousel::find($banner->id)->display_at, 'a posted display_at changes no placement');
        $this->assertFalse(Schema::hasColumn('home_carousels', 'display_at'));
    }

    public function test_deleting_a_banner_takes_its_shown_rows_with_it(): void
    {
        $user = DB::table('users')->insertGetId(['name' => 'QA shown', 'created_at' => now(), 'updated_at' => now()]);
        $banner = Banner::create(['image_url' => 'banners/d.webp', 'is_active' => true]);
        $other = Banner::create(['image_url' => 'banners/e.webp', 'is_active' => true]);
        DB::table('user_banner_shows')->insert([['user_id' => $user, 'banner_id' => $banner->id], ['user_id' => $user, 'banner_id' => $other->id]]);

        $banner->delete();

        $this->assertSame(0, DB::table('user_banner_shows')->where('banner_id', $banner->id)->count());
        $this->assertSame(1, DB::table('user_banner_shows')->where('banner_id', $other->id)->count(), 'another banner keeps its rows');
    }

    public function test_the_panel_form_hands_the_publish_switch_over_as_1_or_0(): void
    {
        $banner = Banner::create(['image_url' => 'banners/c.webp', 'is_active' => true, 'publish' => 1]);
        $this->assertNotNull($banner->fresh()->publish_at, 'the switch field posts on as its state value 1: the banner is published');

        $banner->fresh()->update(['publish' => 0]);
        $this->assertNull($banner->fresh()->publish_at);
    }

    public function test_the_publish_switch_stamps_publish_at_and_a_save_without_it_leaves_it(): void
    {
        $banner = Banner::create(['image_url' => 'banners/a.webp', 'is_active' => true, 'publish' => 'on']);
        $this->assertNotNull($banner->fresh()->publish_at);
        $stamp = $banner->fresh()->publish_at;

        $banner->fresh()->update(['is_active' => false]);   // the grid's switch: a PUT with that one field
        $this->assertSame($stamp, $banner->fresh()->publish_at, 'toggling is_active in the grid does not unpublish');

        $banner->fresh()->update(['publish' => 'off']);
        $this->assertNull($banner->fresh()->publish_at);

        $this->assertNull(Banner::create(['image_url' => 'banners/b.webp', 'is_active' => true])->fresh()->publish_at, 'no switch, never published');
    }

    public function test_the_dead_columns_are_gone(): void
    {
        foreach (['display_discover', 'display_qa_strip_a', 'display_qa_strip_b', 'display_country', 'display_at', 'contents', 'duration'] as $column) {
            $this->assertFalse(Schema::hasColumn('home_carousels', $column), "home_carousels.{$column}");
        }
        foreach (['sort', 'created_by', 'updated_by'] as $column) {
            $this->assertFalse(Schema::hasColumn('banners', $column), "banners.{$column}");
        }
        $this->assertStringNotContainsString("'room'", (string) DB::selectOne("SHOW COLUMNS FROM home_carousel_displays WHERE Field = 'display_type'")->Type);
    }
}
