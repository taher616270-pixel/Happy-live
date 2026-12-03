<?php

namespace Modules\Events\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Events\Ports\EventRewardReports;
use Modules\Events\Ports\EventSpotlight;
use Modules\Events\Services\EventRewardReportsService;
use Modules\Events\Services\EventSpotlightService;
use Tests\TestCase;

/**
 * The base reaches the events feature through two ports instead of importing its classes: EventRewardReports and
 * EventSpotlight. This file proves the feature side: it binds the ports. (The AchievementGranted event is gone with the custom
 * medals, Achievement 3.0.0: NoMedalWithoutAnAchievementTest holds that. The Null stand-ins are gone too: a consumer of a port owns its
 * default answer through FeatureCalls, so the "nothing without the feature" side is tested at the consumers.)
 */
class EventsPortsCutTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_events_feature_binds_both_ports(): void
    {
        $this->assertInstanceOf(EventRewardReportsService::class, app(EventRewardReports::class));
        $this->assertInstanceOf(EventSpotlightService::class, app(EventSpotlight::class));
    }

    public function test_the_feature_refuses_unknown_types_and_treats_a_missing_prize_as_already_claimed(): void
    {
        $reports = app(EventRewardReports::class);

        $this->assertSame(['items' => [], 'total' => 0], $reports->list('nonsense', null, 10, 1));
        $this->assertFalse($reports->reclaim('nonsense', 1));
        $this->assertTrue($reports->reclaim('weekly', 2147483000), 'a prize that is already gone is a no-op, not a failure');
        $this->assertSame([null, null, '', ''], app(EventSpotlight::class)->previousWinnerCard('nonsense'));
    }

    public function test_the_list_of_a_type_with_no_rows_is_an_empty_page(): void
    {
        $this->assertSame(0, app(EventRewardReports::class)->list('pk_event', 2147483000, 10, 1)['total']);
    }
}
