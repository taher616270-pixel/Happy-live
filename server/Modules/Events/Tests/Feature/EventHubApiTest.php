<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use App\Support\FeatureSwitch;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Events\Support\EventHubCards;
use Tests\TestCase;

/**
 * GET /api/events as the app asks it: one card per kind of event whose feature is on, with the state worked out by the server, the
 * translated name, and the address of the event's page. Every add-on registered its own card; none is named by the events feature.
 */
final class EventHubApiTest extends TestCase
{
    use DatabaseTransactions;

    private string $bearer;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        // a seeded database holds the rounds the bootstrap seeders opened; the test counts its own (rolled back with the transaction)
        DB::table('weekly_stars')->delete();
        $this->bearer = 'Bearer ' . User::factory()->create()->createToken('qa')->plainTextToken;
    }

    protected function tearDown(): void
    {
        foreach (['events', 'weekly_star', 'charge_king', 'event_weekly_cp', 'game_welfare', 'pk_event'] as $slug) {
            Cache::forget('app_feature_status_' . $slug);
        }
        FeatureSwitch::flush();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function app(string $lang = 'en'): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/events', ['Authorization' => $this->bearer, 'Accept-Language' => $lang]);
    }

    private function round(string $type, string $start, string $end): void
    {
        DB::table('weekly_stars')->insert(['type' => $type, 'start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function switchOff(string $slug): void
    {
        AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 0]);
        Cache::forget('app_feature_status_' . $slug);
        FeatureSwitch::flush();
    }

    /** @return array<string, array<string, mixed>> the cards by kind */
    private function cards(string $lang = 'en'): array
    {
        return collect($this->app($lang)->assertOk()->json('data'))->keyBy('type')->all();
    }

    public function test_every_installed_kind_registered_its_own_card_in_the_order_it_gave(): void
    {
        $this->assertSame(['weekly_star', 'charge_event', 'weekly_cp', 'game_welfare', 'pk_event'], collect(EventHubCards::all())->sortBy('order')->keys()->values()->all());
    }

    /** The official PK had no card, so the events tab never listed it while its round was running (12-01). */
    public function test_the_official_pk_is_listed_while_its_round_is_running_in_both_languages(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('pk_events')) {
            $this->markTestSkipped('pk_event is not installed: it has no table.');
        }
        DB::table('pk_events')->delete();
        $today = Carbon::today();
        DB::table('pk_events')->insert(['start_date' => $today->copy()->subDays(2)->toDateString(), 'end_date' => $today->copy()->addDays(5)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('general_roles')->updateOrInsert(['type' => 'pk_event'], ['url' => '/pk-event-view']);

        $card = $this->cards()['pk_event'];

        $this->assertSame('live', $card['state']);
        $this->assertSame('Official PK', $card['title']);
        $this->assertStringEndsWith('/pk-event-view', $card['url']);
        $this->assertSame($today->copy()->addDays(5)->startOfDay()->toIso8601String(), $card['ends_at']);
        $this->assertSame('الـPK الرسمي', $this->cards('ar')['pk_event']['title']);

        DB::table('pk_events')->delete();
        $this->assertArrayNotHasKey('pk_event', $this->cards(), 'no round at all: no card');
    }

    private function pkRound(string $start, string $end): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('pk_events')) {
            $this->markTestSkipped('pk_event is not installed: it has no table.');
        }
        DB::table('pk_events')->insert(['start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_official_pk_is_not_listed_when_its_feature_is_switched_off(): void
    {
        DB::table('pk_events')->delete();
        $today = Carbon::today();
        $this->pkRound($today->copy()->subDay()->toDateString(), $today->copy()->addDays(6)->toDateString());
        $this->assertArrayHasKey('pk_event', $this->cards(), 'on: listed');

        $this->switchOff('pk_event');

        $this->assertArrayNotHasKey('pk_event', $this->cards());
    }

    public function test_a_pk_round_that_has_not_started_is_upcoming_and_one_that_ended_is_ended(): void
    {
        DB::table('pk_events')->delete();
        $today = Carbon::today();
        $this->pkRound($today->copy()->addDays(3)->toDateString(), $today->copy()->addDays(10)->toDateString());
        $card = $this->cards()['pk_event'];
        $this->assertSame('upcoming', $card['state']);
        $this->assertSame($today->copy()->addDays(3)->startOfDay()->toIso8601String(), $card['starts_at']);

        DB::table('pk_events')->delete();
        $this->pkRound($today->copy()->subDays(10)->toDateString(), $today->copy()->subDays(3)->toDateString());
        $card = $this->cards()['pk_event'];
        $this->assertSame('ended', $card['state']);
        $this->assertSame($today->copy()->subDays(3)->startOfDay()->toIso8601String(), $card['ends_at']);

        DB::table('pk_events')->delete();
        $this->pkRound($today->copy()->subDays(30)->toDateString(), $today->copy()->subDays(23)->toDateString());
        $this->assertArrayNotHasKey('pk_event', $this->cards(), 'ended more than seven days ago: off the list');
    }

    public function test_the_pk_round_that_opened_on_the_end_day_is_the_one_shown(): void
    {
        DB::table('pk_events')->delete();
        $today = Carbon::today();
        $this->pkRound($today->copy()->subDays(7)->toDateString(), $today->toDateString());
        $this->pkRound($today->toDateString(), $today->copy()->addDays(7)->toDateString());

        $card = $this->cards()['pk_event'];

        $this->assertSame('live', $card['state']);
        $this->assertSame($today->copy()->addDays(7)->startOfDay()->toIso8601String(), $card['ends_at'], 'two rounds meet on that day: the newer one is shown');
    }

    public function test_a_card_carries_what_the_app_reads_key_by_key(): void
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDays(2)->toDateString(), $today->copy()->addDays(5)->toDateString());
        DB::table('general_roles')->updateOrInsert(['type' => 'weekly_star'], ['url' => '/weekly-star-view']);

        $card = $this->cards()['weekly_star'];

        $this->assertSame(['type', 'title', 'subtitle', 'state', 'starts_at', 'ends_at', 'url', 'order'], array_keys($card));
        $this->assertSame('live', $card['state']);
        $this->assertSame('Weekly Star', $card['title']);
        $this->assertStringEndsWith('/weekly-star-view', $card['url']);
        $this->assertSame($today->copy()->subDays(2)->startOfDay()->toIso8601String(), $card['starts_at']);
        $this->assertSame($today->copy()->addDays(5)->startOfDay()->toIso8601String(), $card['ends_at'], 'the gifts stop counting and the winners are paid at 00:00 of the end date');
    }

    public function test_the_title_is_in_the_language_of_the_request(): void
    {
        $this->round('weekly_star', Carbon::today()->toDateString(), Carbon::today()->addWeek()->toDateString());

        $this->assertSame('النجمة الأسبوعية', $this->cards('ar')['weekly_star']['title']);
    }

    public function test_the_state_is_worked_out_on_the_server_live_upcoming_ended(): void
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDay()->toDateString(), $today->copy()->addDays(6)->toDateString());
        $this->round('weekly_cp', $today->copy()->addDays(3)->toDateString(), $today->copy()->addDays(10)->toDateString());

        $cards = $this->cards();

        $this->assertSame('live', $cards['weekly_star']['state']);
        $this->assertSame('upcoming', $cards['weekly_cp']['state']);
        $this->assertSame('live', $cards['charge_event']['state'], 'the charge king runs the calendar month');
    }

    public function test_the_round_is_ended_the_moment_the_winners_are_paid_not_a_day_later(): void
    {
        $end = Carbon::today()->addDays(3);
        $this->round('weekly_star', Carbon::today()->subDays(4)->toDateString(), $end->toDateString());

        Carbon::setTestNow($end->copy()->subSecond());
        $this->assertSame('live', $this->cards()['weekly_star']['state']);

        Carbon::setTestNow($end->copy());
        $this->assertSame('ended', $this->cards()['weekly_star']['state'], 'at 00:00 of the end date the daily command pays and the gifts stop counting');
        Carbon::setTestNow();
    }

    public function test_the_round_that_opened_on_the_end_day_is_the_one_shown_live(): void
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDays(7)->toDateString(), $today->toDateString());
        $this->round('weekly_star', $today->toDateString(), $today->copy()->addDays(7)->toDateString());

        $card = $this->cards()['weekly_star'];

        $this->assertSame('live', $card['state']);
        $this->assertSame($today->copy()->addDays(7)->startOfDay()->toIso8601String(), $card['ends_at']);
    }

    public function test_an_ended_round_shows_for_seven_days_only(): void
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDays(12)->toDateString(), $today->copy()->subDays(5)->toDateString());
        $this->round('weekly_cp', $today->copy()->subDays(20)->toDateString(), $today->copy()->subDays(13)->toDateString());

        $cards = $this->cards();

        $this->assertSame('ended', $cards['weekly_star']['state']);
        $this->assertArrayNotHasKey('weekly_cp', $cards, 'ended 13 days ago: off the list');
    }

    public function test_a_round_still_on_wins_over_an_older_ended_one_and_an_upcoming_one(): void
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDays(9)->toDateString(), $today->copy()->subDays(2)->toDateString());
        $this->round('weekly_star', $today->copy()->subDay()->toDateString(), $today->copy()->addDays(6)->toDateString());
        $this->round('weekly_star', $today->copy()->addDays(7)->toDateString(), $today->copy()->addDays(14)->toDateString());

        $this->assertSame('live', $this->cards()['weekly_star']['state']);
    }

    public function test_the_list_is_ordered_live_then_upcoming_then_ended(): void // the day-long card of the game welfare ends first
    {
        $today = Carbon::today();
        $this->round('weekly_star', $today->copy()->subDays(10)->toDateString(), $today->copy()->subDays(3)->toDateString());
        $this->round('weekly_cp', $today->copy()->addDays(2)->toDateString(), $today->copy()->addDays(9)->toDateString());

        $this->assertSame(['game_welfare', 'charge_event', 'weekly_cp', 'weekly_star'], collect($this->app()->assertOk()->json('data'))->pluck('type')->all());
    }

    public function test_a_kind_with_no_round_has_no_card(): void
    {
        $this->assertArrayNotHasKey('weekly_star', $this->cards());
        $this->assertArrayNotHasKey('weekly_cp', $this->cards());
    }

    public function test_a_kind_whose_add_on_is_off_has_no_card_and_the_others_stay(): void
    {
        $this->round('weekly_star', Carbon::today()->toDateString(), Carbon::today()->addWeek()->toDateString());
        $this->round('weekly_cp', Carbon::today()->toDateString(), Carbon::today()->addWeek()->toDateString());
        $this->switchOff('weekly_star');

        $cards = $this->cards();

        $this->assertArrayNotHasKey('weekly_star', $cards);
        $this->assertArrayHasKey('weekly_cp', $cards);
        $this->assertArrayHasKey('charge_event', $cards);
    }

    public function test_each_add_on_switch_hides_only_its_own_card(): void
    {
        $this->round('weekly_cp', Carbon::today()->toDateString(), Carbon::today()->addWeek()->toDateString());
        $this->switchOff('charge_king');
        $this->assertArrayNotHasKey('charge_event', $this->cards());
        $this->assertArrayHasKey('weekly_cp', $this->cards());

        $this->switchOff('event_weekly_cp');
        $this->assertArrayNotHasKey('weekly_cp', $this->cards());
    }

    public function test_the_api_is_closed_with_the_events_feature(): void
    {
        $this->switchOff('events');

        $this->app()->assertNotFound();
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/events')->assertUnauthorized();
    }

    public function test_the_events_tab_is_open_while_the_feature_is_installed(): void
    {
        $this->assertArrayHasKey('events', \App\Support\HomeTabs::answer());
    }
}
