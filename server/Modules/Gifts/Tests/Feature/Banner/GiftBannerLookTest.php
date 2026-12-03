<?php

namespace Modules\Gifts\Tests\Feature\Banner;

use App\Models\Setting;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\GiftBannerRange;
use Modules\Gifts\Support\GiftBannerLook;
use Tests\TestCase;

/**
 * Owner 2026-11-11/12: the strip a costly gift draws is the sender's VIP strip when his level has one, else the strip of the coin range the
 * gift is worth, else the default strip, else none (the app draws its own). The VIP feature answers through the call `vip.privilege_item`; the
 * Gifts never name it, so these tests stand in for it and also run it absent.
 */
class GiftBannerLookTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string,mixed> the calls the process had, put back after each test */
    private array $savedCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->savedCalls = $calls->getValue();
        // the VIP answer is not there unless a test puts it
        $calls->setValue(null, array_diff_key($this->savedCalls, ['vip.privilege_item' => 1]));

        Cache::forget(GiftBannerRange::CACHE_KEY);
        DB::table('f_gifts__banner_ranges')->delete();
        $this->forgetDefaults();
        Cache::forget('gift_banner:vip:7');
    }

    private function forgetDefaults(): void
    {
        // the rows a rolled-back test wrote are gone, the cached values of a settings read are not: forget both
        Setting::whereIn('key', [GiftBannerLook::DEFAULT_IMAGE_KEY, GiftBannerLook::DEFAULT_TYPE_KEY])->get()->each->delete();
        foreach ([GiftBannerLook::DEFAULT_IMAGE_KEY, GiftBannerLook::DEFAULT_TYPE_KEY] as $key) {
            \App\Helpers\Common::forgetSettingCaches($key);
        }
        // the test cache is the in-process array store: nothing a rolled-back test cached may answer the next one
        DB::table('settings')->whereIn('key', [GiftBannerLook::DEFAULT_IMAGE_KEY, GiftBannerLook::DEFAULT_TYPE_KEY])->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->forgetDefaults();
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        Cache::forget(GiftBannerRange::CACHE_KEY);
        Cache::forget('gift_banner:vip:7');
        parent::tearDown();
    }

    private function range(int $min, ?int $max, string $img, bool $on = true, string $type = 'svga'): GiftBannerRange
    {
        return GiftBannerRange::create(['min_coins' => $min, 'max_coins' => $max, 'banner_image' => $img, 'image_type' => $type, 'status' => $on]);
    }

    private function vipAnswers(?array $item): void
    {
        FeatureCalls::register('vip.privilege_item', 'vip', fn (int $userId, int $kind): ?array => $item);
    }

    public function test_nothing_set_means_the_app_draws_its_own(): void
    {
        $this->assertNull(GiftBannerLook::for(5000, 7));
    }

    public function test_the_default_strip_answers_when_no_range_does(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.svga');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');

        $this->assertSame(['img' => 'files/default.svga', 'type' => 'svga'], GiftBannerLook::for(5000, 7));
    }

    public function test_a_default_with_no_type_or_another_type_is_not_drawn(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.png');

        $this->assertNull(GiftBannerLook::for(5000, 7), 'a picture with no type is not an SVGA strip: the app draws its own');

        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'mp4');
        $this->assertNull(GiftBannerLook::for(5000, 7));

        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, ' SVGA ');
        $this->assertSame(['img' => 'files/default.png', 'type' => 'svga'], GiftBannerLook::for(5000, 7), 'the type is read by what it says, not by its spelling');
    }

    public function test_a_vip_product_with_only_a_picture_falls_to_the_range(): void
    {
        $this->range(2000, 9999, 'files/low.svga');

        foreach ([['img' => 'files/vip.png', 'type' => 'png'], ['img' => 'files/vip.mp4', 'type' => 'mp4'], ['img' => 'files/vip.svga', 'type' => '']] as $answer) {
            Cache::forget('gift_banner:vip:7');
            $this->vipAnswers($answer);
            $this->assertSame('files/low.svga', GiftBannerLook::for(5000, 7)['img'], 'not an SVGA strip: ' . json_encode($answer));
        }
    }

    public function test_a_stored_range_of_another_type_is_not_drawn(): void
    {
        $this->range(2000, 9999, 'files/low.png', type: 'png');

        $this->assertNull(GiftBannerLook::for(5000, 7));
    }

    public function test_the_range_a_gift_falls_in_beats_the_default(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.svga');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');
        $this->range(2000, 9999, 'files/low.svga');
        $this->range(10000, 19999, 'files/mid.svga');

        $this->assertSame('files/low.svga', GiftBannerLook::for(2000, 7)['img'], 'the start is inside the range');
        $this->assertSame('files/low.svga', GiftBannerLook::for(9999, 7)['img'], 'the end is inside the range');
        $this->assertSame('files/mid.svga', GiftBannerLook::for(10000, 7)['img']);
        $this->assertSame('files/default.svga', GiftBannerLook::for(1999, 7)['img'], 'under every range: the default');
        $this->assertSame('files/default.svga', GiftBannerLook::for(20000, 7)['img'], 'above every closed range: the default');
    }

    public function test_the_last_range_may_have_no_end(): void
    {
        $this->range(20000, null, 'files/top.svga');

        $this->assertSame('files/top.svga', GiftBannerLook::for(20000, 7)['img']);
        $this->assertSame('files/top.svga', GiftBannerLook::for(8_000_000_000_000_000, 7)['img']);
        $this->assertNull(GiftBannerLook::for(19999, 7));
    }

    public function test_a_range_that_is_off_answers_nothing(): void
    {
        $this->range(2000, 9999, 'files/off.svga', on: false);

        $this->assertNull(GiftBannerLook::for(5000, 7));
    }

    public function test_when_two_ranges_both_hold_the_gift_the_higher_start_wins(): void
    {
        $this->range(1000, 50000, 'files/wide.svga');
        $this->range(5000, 9999, 'files/narrow.svga');

        $this->assertSame('files/narrow.svga', GiftBannerLook::for(6000, 7)['img']);
    }

    public function test_the_vip_strip_beats_the_range_and_the_default(): void
    {
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_IMAGE_KEY, 'files/default.svga');
        (new \App\Services\SettingsService())->set(GiftBannerLook::DEFAULT_TYPE_KEY, 'svga');
        $this->range(2000, 9999, 'files/low.svga');
        $this->vipAnswers(['img' => 'files/vip3.svga', 'type' => 'svga']);

        $this->assertSame(['img' => 'files/vip3.svga', 'type' => 'svga'], GiftBannerLook::for(5000, 7));
    }

    public function test_a_vip_with_no_strip_falls_to_the_range(): void
    {
        $this->range(2000, 9999, 'files/low.svga');

        foreach ([null, [], ['img' => ''], ['img' => '   ', 'type' => 'svga']] as $answer) {
            Cache::forget('gift_banner:vip:7');
            $this->vipAnswers($answer);
            $this->assertSame('files/low.svga', GiftBannerLook::for(5000, 7)['img'], 'an answer with no picture is "none": ' . json_encode($answer));
        }
    }

    public function test_the_vip_is_asked_for_the_kind_this_feature_registered_and_for_the_sender(): void
    {
        $asked = [];
        FeatureCalls::register('vip.privilege_item', 'vip', function (int $userId, int $kind) use (&$asked): ?array {
            $asked[] = [$userId, $kind];

            return null;
        });

        GiftBannerLook::for(5000, 7);

        $this->assertSame([[7, GiftBannerLook::VIP_KIND]], $asked);
    }

    public function test_without_the_vip_feature_nobody_is_asked_and_the_range_answers(): void
    {
        $this->range(2000, 9999, 'files/low.svga');

        $this->assertFalse(FeatureCalls::has('vip.privilege_item'));
        $this->assertSame('files/low.svga', GiftBannerLook::for(5000, 7)['img']);
    }

    public function test_a_guest_sender_is_not_asked_of_the_vip(): void
    {
        $asked = 0;
        FeatureCalls::register('vip.privilege_item', 'vip', function () use (&$asked): ?array {
            $asked++;

            return ['img' => 'files/vip.svga', 'type' => 'svga'];
        });

        $this->assertNull(GiftBannerLook::for(5000, 0));
        $this->assertSame(0, $asked);
    }

    public function test_saving_or_deleting_a_range_is_seen_on_the_next_gift(): void
    {
        $range = $this->range(2000, 9999, 'files/before.svga');
        $this->assertSame('files/before.svga', GiftBannerLook::for(5000, 7)['img'], 'warms the cache');

        $range->update(['banner_image' => 'files/after.svga']);
        $this->assertSame('files/after.svga', GiftBannerLook::for(5000, 7)['img'], 'a save forgets the cached ranges');

        $range->delete();
        $this->assertNull(GiftBannerLook::for(5000, 7), 'a delete forgets them too');
    }

    public function test_a_costly_gift_reads_the_ranges_from_the_cache_not_the_database(): void
    {
        $this->range(2000, 9999, 'files/low.svga');
        GiftBannerLook::for(5000, 7);

        DB::enableQueryLog();
        DB::flushQueryLog();
        GiftBannerLook::for(5000, 7);
        $reads = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'f_gifts__banner_ranges'));
        DB::disableQueryLog();

        $this->assertCount(0, $reads);
    }

    public function test_overlap_check_sees_a_range_that_shares_any_coin(): void
    {
        $existing = $this->range(2000, 9999, 'files/a.svga');

        $this->assertTrue(GiftBannerRange::overlaps(9999, 12000), 'shares the last coin');
        $this->assertTrue(GiftBannerRange::overlaps(1000, 2000), 'shares the first coin');
        $this->assertTrue(GiftBannerRange::overlaps(3000, 4000), 'inside');
        $this->assertTrue(GiftBannerRange::overlaps(1000, null), 'an open end reaches it');
        $this->assertFalse(GiftBannerRange::overlaps(10000, 19999), 'starts right after');
        $this->assertFalse(GiftBannerRange::overlaps(0, 1999), 'ends right before');
        $this->assertFalse(GiftBannerRange::overlaps(2000, 9999, (int) $existing->id), 'a range does not overlap itself');
    }

    public function test_an_open_ended_range_blocks_everything_above_its_start(): void
    {
        $this->range(20000, null, 'files/top.svga');

        $this->assertTrue(GiftBannerRange::overlaps(50000, 60000));
        $this->assertFalse(GiftBannerRange::overlaps(0, 19999));
    }

    public function test_the_vip_kind_is_registered_as_an_item_privilege_by_the_gifts(): void
    {
        $row = \App\Admin\Support\PanelSlots::get('vip.privileges', (string) GiftBannerLook::VIP_KIND);

        $this->assertNotNull($row);
        $this->assertSame('item', $row['mode']);
        $this->assertSame('gifts', \App\Admin\Support\PanelSlots::ownerOf('vip.privileges', (string) GiftBannerLook::VIP_KIND));
    }
}
