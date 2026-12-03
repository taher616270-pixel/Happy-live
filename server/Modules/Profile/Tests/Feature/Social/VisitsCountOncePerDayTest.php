<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Contracts\PushProvider;
use App\Events\Users\ProfileOpened;
use App\Events\UnreadCounterIndividual;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use App\Support\OfficialMessageInbox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Profile\Social\Api\ProfileVisits;
use Modules\Profile\Social\Jobs\UserVisitJob;
use Modules\Profile\Tests\Support\HidesVisitsHolders;
use Tests\TestCase;

/**
 * The owner's rule for a visit (11-04): the first visit of a day counts, a later visit of the same day only moves the visit time, pushes
 * again and moves the day's one bell row to now (unread again). The pair keeps ONE row; the three ways a profile can be opened (the screen's queued job, the v2 screen, the plain read) are
 * the same rule; the visitor's "hide my visits" privilege leaves no trace.
 */
final class VisitsCountOncePerDayTest extends TestCase
{
    use DatabaseTransactions;
    use HidesVisitsHolders;

    private object $push;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        NotificationTemplates::plant($defs, 'profile');

        $this->push = new class implements PushProvider {
            public array $sent = [];

            public function key(): string
            {
                return 'recording-visits';
            }

            public function label(): string
            {
                return 'Recording';
            }

            public function configured(): bool
            {
                return true;
            }

            public function settingsView(): ?string
            {
                return null;
            }

            public function send(array $tokens, string $title, string $body, array $data = [], array $options = []): mixed
            {
                $this->sent[] = compact('tokens', 'title', 'body', 'data', 'options');

                return null;
            }
        };
        app(PushProviders::class)->register($this->push);
        (new SettingsService())->set(PushProviders::SETTING, 'recording-visits');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function people(): array
    {
        return [
            User::factory()->create(['lan' => 'en', 'name' => 'Karim']),
            User::factory()->create(['lan' => 'en', 'notification_id' => 'tok-owner', 'is_logout' => 0, 'name' => 'Owner']),
        ];
    }

    private function visits(): ProfileVisits
    {
        return app(ProfileVisits::class);
    }

    private function rows(User $owner): array
    {
        return DB::table('profile_visitors')->where('user_id', $owner->id)->get(['visitor_id', 'created_at', 'updated_at'])->all();
    }

    private function bell(User $owner): int
    {
        return OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->count();
    }

    private function counterEvents(): int
    {
        return Event::dispatched(UnreadCounterIndividual::class)->filter(fn ($e) => $e[0]->type === 'visit-profile')->count();
    }

    public function test_the_first_visit_of_the_day_is_one_row_one_bell_row_one_counter_event_and_a_push(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();

        $this->visits()->recordVisit($visitor, $owner);

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-04 06:00:00', $rows[0]->created_at);
        $this->assertSame('2026-11-04 06:00:00', $rows[0]->updated_at);
        $this->assertSame(1, $this->bell($owner));
        $this->assertSame(1, $this->counterEvents());
        $this->assertCount(1, $this->push->sent);
        $this->assertSame('Karim visited your profile', $this->push->sent[0]['body']);
    }

    public function test_a_return_the_same_day_moves_the_time_and_pushes_again_but_counts_nothing_more(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();
        $this->visits()->recordVisit($visitor, $owner);

        Carbon::setTestNow('2026-11-04 11:00:00');
        $this->visits()->recordVisit($visitor, $owner);

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows, 'one row for the pair');
        $this->assertSame('2026-11-04 11:00:00', $rows[0]->updated_at, 'the visit time is the last visit');
        $this->assertSame('2026-11-04 06:00:00', $rows[0]->created_at, 'the day still counts from its first visit: the red dot of the list does not grow');
        $this->assertSame(1, $this->counterEvents(), 'no second counter event');
        $this->assertCount(2, $this->push->sent, 'a new push for the new visit');
        $this->assertSame(1, $this->bell($owner), 'the bell keeps one row of this visitor for the day');
    }

    public function test_a_return_the_same_day_moves_the_one_bell_row_to_now_and_makes_it_unread_again(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();
        $this->visits()->recordVisit($visitor, $owner);
        $first = OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->firstOrFail();
        Carbon::setTestNow('2026-11-04 07:00:00');
        $this->assertTrue(OfficialMessageInbox::mark($owner->id, (int) $first->id, true));
        $this->assertSame(1, DB::table('official_message_reads')->where('official_message_id', $first->id)->count(), 'he read it');

        Carbon::setTestNow('2026-11-04 11:00:00');
        $this->visits()->recordVisit($visitor, $owner);

        $rows = OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->get();
        $this->assertCount(1, $rows, 'still one bell row, not two');
        $this->assertSame((int) $first->id, (int) $rows[0]->id, 'the same row');
        $this->assertSame('2026-11-04 11:00:00', $rows[0]->created_at->format('Y-m-d H:i:s'), 'dated now: the bell lists it first again');
        $this->assertSame(0, DB::table('official_message_reads')->where('official_message_id', $first->id)->count(), 'unread again');
        $this->assertSame((string) $first->id, $this->push->sent[1]['data']['official_message_id'], 'the push of the return opens that row');
    }

    public function test_two_visitors_the_same_day_are_two_bell_rows_and_each_return_moves_its_own(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$karim, $owner] = $this->people();
        $laila = User::factory()->create(['lan' => 'en', 'name' => 'Laila']);
        $this->visits()->recordVisit($karim, $owner);
        Carbon::setTestNow('2026-11-04 07:00:00');
        $this->visits()->recordVisit($laila, $owner);

        Carbon::setTestNow('2026-11-04 09:00:00');
        $this->visits()->recordVisit($karim, $owner);

        $this->assertSame(2, $this->bell($owner), 'a row for each visitor');
        $byVisitor = OfficialMessage::query()->where('user_id', $owner->id)->where('kind', 'profile.visit_profile')->pluck('created_at', 'from_user_id');
        $this->assertSame('2026-11-04 09:00:00', $byVisitor[$karim->id]->format('Y-m-d H:i:s'), 'Karim returned: his row moved');
        $this->assertSame('2026-11-04 07:00:00', $byVisitor[$laila->id]->format('Y-m-d H:i:s'), 'Laila did not: her row stays');
        $this->assertSame(2, $this->counterEvents(), 'two visitors, two counted first visits');
    }

    public function test_a_visit_on_the_next_day_counts_again(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 23:50:00');
        [$visitor, $owner] = $this->people();
        $this->visits()->recordVisit($visitor, $owner);

        Carbon::setTestNow('2026-11-05 00:10:00');
        $this->visits()->recordVisit($visitor, $owner);

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-05 00:10:00', $rows[0]->created_at);
        $this->assertSame(2, $this->counterEvents());
        $this->assertSame(2, $this->bell($owner));
    }

    public function test_the_three_ways_in_are_one_rule(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();

        // the plain profile read used to write silently, with no daily check and no notification
        $this->visits()->logVisit($owner, $visitor->id);
        $this->assertSame(1, $this->bell($owner), 'the silent way tells the owner now');
        $this->assertSame(1, $this->counterEvents());

        Carbon::setTestNow('2026-11-04 07:00:00');
        $this->visits()->recordVisit($visitor, $owner);
        Carbon::setTestNow('2026-11-04 08:00:00');
        (new UserVisitJob($visitor->id, $owner->id))->handle();

        $this->assertCount(1, $this->rows($owner));
        $this->assertSame('2026-11-04 08:00:00', $this->rows($owner)[0]->updated_at);
        $this->assertSame(1, $this->counterEvents(), 'counted once a day, whichever way the visits came');
        $this->assertSame(1, $this->bell($owner));
        $this->assertCount(3, $this->push->sent);
    }

    public function test_opening_the_profile_of_another_person_queues_every_visit_even_a_second_one_of_the_same_day(): void
    {
        Bus::fake([UserVisitJob::class]);
        [$visitor, $owner] = $this->people();

        $this->visits()->queueVisit($visitor->id, $owner->id);
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->visits()->queueVisit($visitor->id, $owner->id);

        Bus::assertDispatchedTimes(UserVisitJob::class, 2);
    }

    public function test_the_event_of_the_base_reaches_the_rule(): void
    {
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();

        event(new ProfileOpened((int) $visitor->id, (int) $owner->id, ProfileOpened::LOG));

        $this->assertCount(1, $this->rows($owner));
        $this->assertSame(1, $this->bell($owner));
    }

    public function test_nobody_is_a_visitor_of_his_own_profile(): void
    {
        [, $owner] = $this->people();

        $this->visits()->recordVisit($owner, $owner);

        $this->assertSame([], $this->rows($owner));
        $this->assertSame([], $this->push->sent);
    }

    public function test_a_visitor_with_hidden_visits_leaves_no_row_no_bell_no_push_on_any_of_the_ways_in(): void
    {
        [$hider, $owner] = $this->people();
        $this->holders([$hider->id]);

        $this->visits()->recordVisit($hider, $owner);
        $this->visits()->logVisit($owner, $hider->id);
        (new UserVisitJob($hider->id, $owner->id))->handle();

        $this->assertSame([], $this->rows($owner));
        $this->assertSame(0, $this->bell($owner));
        $this->assertSame([], $this->push->sent);
    }

    /** a queue worker lives long: the connection still holds "already counted today" from the visit before, and a NEW pair must not read it */
    public function test_the_first_visit_of_a_new_pair_counts_although_the_visit_before_it_on_the_same_connection_did_not(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();
        $second = User::factory()->create(['lan' => 'en', 'name' => 'Second']);

        $this->visits()->recordVisit($visitor, $owner);
        $this->visits()->recordVisit($visitor, $owner);
        $this->visits()->recordVisit($second, $owner);

        $this->assertSame(2, $this->counterEvents(), 'two pairs, two first visits of the day; the return in between counted nothing');
    }

    public function test_a_row_that_counts_from_midnight_sharp_is_already_counted_today(): void
    {
        Event::fake([UnreadCounterIndividual::class]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => '2026-11-04 00:00:00', 'updated_at' => '2026-11-04 00:00:00']);

        $this->visits()->recordVisit($visitor, $owner);

        $rows = $this->rows($owner);
        $this->assertSame(0, $this->counterEvents(), 'the first moment of the day is the day');
        $this->assertSame('2026-11-04 00:00:00', $rows[0]->created_at);
        $this->assertSame('2026-11-04 06:00:00', $rows[0]->updated_at);
    }

    /** the plain profile read tells the base ProfileOpened::LOG; from the event to the database it is the same rule */
    public function test_the_plain_read_event_is_kept_as_a_visit_with_its_bell_row(): void
    {
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();

        event(new ProfileOpened((int) $visitor->id, (int) $owner->id, ProfileOpened::LOG));

        $this->assertCount(1, $this->rows($owner));
        $this->assertSame(1, $this->bell($owner));
    }

    public function test_the_plain_profile_read_is_a_visit_only_when_the_screen_says_so(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Carbon::setTestNow('2026-11-04 06:00:00');
        [$visitor, $owner] = $this->people();
        \Laravel\Sanctum\Sanctum::actingAs($visitor);

        $this->getJson('api/profile/get/' . $owner->id)->assertOk();
        $this->assertSame([], $this->rows($owner), 'a read that did not ask to count is silent: no row');
        $this->assertSame(0, $this->bell($owner));
        $this->assertCount(0, $this->push->sent, 'and no push');

        $this->getJson('api/profile/get/' . $owner->id . '?is_visit=true')->assertOk();
        $this->assertCount(1, $this->rows($owner));
        $this->assertSame(1, $this->bell($owner));
    }

    public function test_the_database_keeps_one_row_per_pair(): void
    {
        [$visitor, $owner] = $this->people();
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, DB::table('profile_visitors')->insertOrIgnore(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]));
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);
    }
}
