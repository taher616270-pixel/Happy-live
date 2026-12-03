<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use App\Models\AppFeature;
use App\Support\FeatureCalls;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Events\Support\EventGiftBadges;
use Tests\TestCase;

/**
 * A gift an event counts wears the event name while the round is on, in whatever section of the gifts box it sits (owner, 2026-11-16).
 * The gifts ask the `gift_badges.events` call once per response; these tests call it the way the gifts do.
 */
final class EventGiftBadgesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        DB::table('weekly_star_gifts')->delete();
        DB::table('weekly_stars')->delete();
    }

    protected function tearDown(): void
    {
        foreach (['events', 'weekly_star', 'event_weekly_cp'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function round(string $type, string $start, string $end, array $giftIds, bool $deleted = false): int
    {
        $id = DB::table('weekly_stars')->insertGetId([
            'type' => $type, 'start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now(),
            'deleted_at' => $deleted ? now() : null,
        ]);
        foreach ($giftIds as $gift) {
            DB::table('weekly_star_gifts')->insert(['weekly_star_id' => $id, 'gift_id' => $gift, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function live(string $type, array $giftIds): int
    {
        return $this->round($type, now()->subDay()->toDateString(), now()->addDays(6)->toDateString(), $giftIds);
    }

    private function ask(array $ids): array
    {
        $this->assertTrue(FeatureCalls::has('gift_badges.events'), 'the events feature answers the badge call of the gifts');

        return FeatureCalls::call('gift_badges.events', [], $ids, null);
    }

    private function texts(array $answer, int $gift): array
    {
        return array_column($answer[$gift] ?? [], 'text');
    }

    private function switchOff(string $slug): void
    {
        AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 0]);
        Cache::forget('app_feature_status_' . $slug);
        FeatureSwitch::flush();
    }

    public function test_a_gift_of_a_round_that_is_on_wears_the_event_name_whatever_its_section(): void
    {
        $this->live('weekly_cp', [101, 102]);
        $this->live('weekly_star', [102, 103]);

        $answer = $this->ask([101, 102, 103, 104]);

        $this->assertSame(['Weekly CP'], $this->texts($answer, 101));
        $this->assertEqualsCanonicalizing(['Weekly CP', 'Weekly Star'], $this->texts($answer, 102), 'a gift two events count wears both names');
        $this->assertSame(['Weekly Star'], $this->texts($answer, 103));
        $this->assertSame(['weekly_cp'], array_column($answer[101], 'event'), 'the badge carries the event key so the app paints it with the event theme');
        $this->assertEqualsCanonicalizing(['weekly_cp', 'weekly_star'], array_column($answer[102], 'event'));
        $this->assertArrayNotHasKey(104, $answer, 'a gift no event counts has no badge');
    }

    public function test_the_name_is_english_in_every_language(): void
    {
        $this->live('weekly_cp', [101]);
        app()->setLocale('ar');

        $this->assertSame(['Weekly CP'], $this->texts($this->ask([101]), 101));
    }

    public function test_a_round_that_ended_or_has_not_started_or_was_deleted_puts_no_badge(): void
    {
        $this->round('weekly_cp', now()->subDays(20)->toDateString(), now()->subDays(13)->toDateString(), [201]);
        $this->round('weekly_cp', now()->addDays(3)->toDateString(), now()->addDays(10)->toDateString(), [202]);
        $this->round('weekly_cp', now()->subDay()->toDateString(), now()->addDays(6)->toDateString(), [203], deleted: true);

        $this->assertSame([], $this->ask([201, 202, 203]));
    }

    public function test_a_switched_off_event_puts_no_badge_and_the_other_still_does(): void
    {
        $this->live('weekly_cp', [301]);
        $this->live('weekly_star', [302]);
        $this->switchOff('event_weekly_cp');

        $answer = $this->ask([301, 302]);

        $this->assertArrayNotHasKey(301, $answer);
        $this->assertSame(['Weekly Star'], $this->texts($answer, 302));
    }

    public function test_the_whole_events_feature_off_answers_nothing(): void
    {
        $this->live('weekly_cp', [401]);
        $this->switchOff('events');

        $this->assertFalse(FeatureCalls::has('gift_badges.events'));
        $this->assertSame([], FeatureCalls::call('gift_badges.events', [], [401], null));
    }

    public function test_a_new_event_kind_gets_the_badge_by_registering_once(): void
    {
        EventGiftBadges::register('zz_new_event', 'events', 'eventweeklycp::hub.gift_badge');
        $this->live('zz_new_event', [501]);

        $this->assertSame(['Weekly CP'], $this->texts($this->ask([501]), 501));
    }

    public function test_one_read_for_the_whole_page_however_many_gifts_and_rounds(): void
    {
        $this->live('weekly_cp', range(600, 640));
        $this->live('weekly_star', range(620, 660));
        $this->ask([1]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $answer = $this->ask(range(600, 660));
        $rounds = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'weekly_star'));
        DB::disableQueryLog();

        $this->assertCount(61, $answer);
        $this->assertCount(1, $rounds, 'one read of the rounds for all the gifts of the page');
    }

    public function test_the_gifts_port_wraps_it_when_it_is_in_the_build(): void
    {
        if (! class_exists(\Modules\Gifts\Support\Gifts\GiftBadges::class)) {
            $this->markTestSkipped('the gifts badge port is not in this build');
        }
        $this->live('weekly_cp', [701]);

        $badges = \Modules\Gifts\Support\Gifts\GiftBadges::forGifts([701, 702], null);

        $this->assertSame('Weekly CP', $badges[701][0]['text']);
        $this->assertArrayNotHasKey(702, $badges);
    }
}
