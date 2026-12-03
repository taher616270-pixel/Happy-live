<?php

namespace Tests\Feature\Notifications;

use App\Contracts\PushProvider;
use App\Events\UnreadCounterIndividual;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\PushProviders;
use App\Services\SettingsService;
use App\Services\UserCounterServices;
use App\Support\OfficialMessageInbox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Notifier::send(..., ['replace' => ['since' => $moment]]): a person who already has a row of THIS event from THIS sender written at or after
 * the moment gets that row updated (the new text, dated now, unread again) instead of a second row. The owner's words: a visitor at 6 in the
 * morning is a notification, a visit again at 11 is another notification, but the list shows one row, dated 11. The option names no feature:
 * it works on any event of the catalogue (account_banned stands in for a visit here).
 */
class NotifierReplaceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
        Event::fake([UnreadCounterIndividual::class]);
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function person(array $with = []): User
    {
        return User::factory()->create($with + ['lan' => 'en', 'name' => 'Sama', 'notification_id' => null]);
    }

    private function at(string $moment): void
    {
        $this->travelTo(Carbon::parse($moment));
    }

    /** the options of a repeated notice: from $sender, replacing a row written at or after $since */
    private function repeat(User $sender, string|int|\DateTimeInterface $since, array $more = []): array
    {
        return ['fromUserId' => $sender->id, 'replace' => ['since' => $since]] + $more;
    }

    /** @return list<object> the rows of the notifications list of $to, oldest id first */
    private function rows(User $to): array
    {
        return DB::table('official_messages')->where('user_id', $to->id)->orderBy('id')->get()->all();
    }

    private function badge(User $u): int
    {
        return (new UserCounterServices)->getUserCountsV2($u, ['system_message'])['system_message'];
    }

    /** @return list<array<string,mixed>> the payloads of every realtime counter event so far, as the app receives them */
    private function notices(): array
    {
        return Event::dispatched(UnreadCounterIndividual::class)->map(fn (array $args) => $args[0]->broadcastWith())->values()->all();
    }

    /** @return array<string,mixed> */
    private function lastNotice(): array
    {
        $all = $this->notices();

        return (array) end($all);
    }

    /** @return list<array<string,mixed>> */
    private function list(User $u): array
    {
        Sanctum::actingAs($u);
        $json = $this->getJson('/api/community/notifications?type=1')->assertOk()->json('data');

        return $json['data'] ?? $json;
    }

    private function recordingPush(): object
    {
        $push = new class implements PushProvider {
            /** @var list<array{tokens:array,title:string,body:string,data:array,options:array}> */
            public array $sent = [];

            public function key(): string
            {
                return 'recording-replace';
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
        app(PushProviders::class)->register($push);
        (new SettingsService())->set(PushProviders::SETTING, 'recording-replace');

        return $push;
    }

    public function test_the_first_send_adds_a_row_and_is_a_new_notice(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $this->at('2026-11-04 06:00:00');

        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, '2026-11-04 00:00:00'));

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows);
        $this->assertSame('account_banned', $rows[0]->kind);
        $this->assertSame($visitor->id, (int) $rows[0]->from_user_id);
        $this->assertSame(['type' => 'official-messages', 'counter' => 1], $this->lastNotice(), 'a row nobody had is new: counted 1, not marked updated');
        $this->assertSame(1, $this->badge($owner));
    }

    public function test_the_same_event_from_the_same_sender_updates_the_row_it_does_not_add_one(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));
        $first = $this->rows($owner)[0];

        $this->at('2026-11-04 11:00:00');
        $result = Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, $since));

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows, 'one row, not two');
        $this->assertSame((int) $first->id, (int) $rows[0]->id, 'the same row: its id does not change');
        $this->assertSame('2026-11-04 11:00:00', $rows[0]->created_at, 'dated by the last visit (the list sorts by it)');
        $this->assertSame('2026-11-04 11:00:00', $rows[0]->updated_at);
        $this->assertStringContainsString('7 hours', $rows[0]->content, 'the new text');
        $this->assertStringNotContainsString('5 hours', $rows[0]->content);
        $this->assertSame(1, $result['in_app'], 'the person was notified in the inbox, as with a new row');

        $listed = $this->list($owner);
        $this->assertCount(1, $listed);
        $this->assertSame('2026-11-04 11:00:00', $listed[0]['created_at'], 'the app sees the moved date');
    }

    public function test_the_updated_row_is_listed_first_by_its_new_date(): void
    {
        $owner = $this->person();
        $a = $this->person();
        $b = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 1], $this->repeat($a, $since));
        $this->at('2026-11-04 07:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 2], $this->repeat($b, $since));
        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 3], $this->repeat($a, $since));

        $listed = $this->list($owner);
        $this->assertCount(2, $listed);
        $this->assertSame($a->id, (int) $listed[0]['from_user_id'], 'A came back last: A is first');
        $this->assertSame('2026-11-04 11:00:00', $listed[0]['created_at']);
        $this->assertSame($b->id, (int) $listed[1]['from_user_id']);
        $this->assertSame('2026-11-04 07:00:00', $listed[1]['created_at'], "B's row was not touched");
    }

    public function test_a_row_that_was_read_is_unread_again_and_the_counter_counts_it(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));
        $id = (int) $this->rows($owner)[0]->id;
        $this->at('2026-11-04 07:00:00');
        $this->assertTrue(OfficialMessageInbox::mark($owner->id, $id, true));
        $this->assertSame(0, $this->badge($owner), 'read: nothing unread');
        $this->assertSame(1, DB::table('official_message_reads')->where('official_message_id', $id)->count());

        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, $since));

        $this->assertSame(0, DB::table('official_message_reads')->where('official_message_id', $id)->count(), 'his read mark of the row is taken away');
        $this->assertSame(1, $this->badge($owner), 'unread again: the badge counts it');
        $listed = $this->list($owner);
        $this->assertCount(1, $listed);
        $this->assertFalse($listed[0]['is_read']);
        $this->assertSame(['type' => 'official-messages', 'counter' => 1, 'updated' => true, 'official_message_id' => $id], $this->lastNotice());
    }

    public function test_a_row_that_was_still_unread_counts_nothing_new_but_says_it_was_updated(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));
        $id = (int) $this->rows($owner)[0]->id;
        $this->assertSame(1, $this->badge($owner));

        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, $since));

        $this->assertSame(1, $this->badge($owner), 'one unread row before, one after: the badge did not grow');
        $this->assertSame(['type' => 'official-messages', 'counter' => 0, 'updated' => true, 'official_message_id' => $id], $this->lastNotice(), 'updated, not new');
        $this->assertCount(2, $this->notices(), 'both sends were told to the app');
    }

    public function test_a_row_older_than_the_moment_is_left_alone_and_a_new_row_is_added(): void
    {
        $owner = $this->person();
        $visitor = $this->person();

        $this->at('2026-11-03 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, '2026-11-03 00:00:00'));
        $old = $this->rows($owner)[0];

        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, '2026-11-04 00:00:00'));

        $rows = $this->rows($owner);
        $this->assertCount(2, $rows, 'yesterday is before the moment: another row');
        $this->assertSame('2026-11-03 06:00:00', $rows[0]->created_at, "yesterday's row is exactly as it was");
        $this->assertStringContainsString('5 hours', $rows[0]->content);
        $this->assertSame($old->id, $rows[0]->id);
        $this->assertStringContainsString('7 hours', $rows[1]->content);
        $this->assertSame(['type' => 'official-messages', 'counter' => 1], $this->lastNotice(), 'a new row is a new notice');
    }

    public function test_a_row_written_exactly_at_the_moment_is_replaced(): void
    {
        $owner = $this->person();
        $visitor = $this->person();

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, '2026-11-04 00:00:00'));
        $this->at('2026-11-04 06:00:01');
        Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, '2026-11-04 06:00:00'));

        $this->assertCount(1, $this->rows($owner), '"at or after": a row written at the very second of the moment is replaced');
        $this->assertSame('2026-11-04 06:00:01', $this->rows($owner)[0]->created_at);

        $this->at('2026-11-04 06:00:02');
        Notifier::send('account_banned', $owner, ['hours' => 9], $this->repeat($visitor, '2026-11-04 06:00:02'));
        $this->assertCount(2, $this->rows($owner), 'the row dated 06:00:01 is a second before the moment 06:00:02: a new row');
    }

    public function test_another_sender_another_event_or_another_person_is_never_the_row_to_replace(): void
    {
        $owner = $this->person();
        $other = $this->person();
        $a = $this->person();
        $b = $this->person();
        $since = '2026-11-04 00:00:00';
        $this->at('2026-11-04 06:00:00');

        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($a, $since));
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($b, $since));
        Notifier::send('account_banned', $other, ['hours' => 5], $this->repeat($a, $since));
        Notifier::send('account_banned_permanent', $owner, [], $this->repeat($a, $since));

        $this->assertCount(3, $this->rows($owner), 'sender A, sender B and a different event: three rows');
        $this->assertCount(1, $this->rows($other), "A's visit to somebody else is that person's own row");
        $this->assertSame(['type' => 'official-messages', 'counter' => 1], $this->lastNotice());

        // and the same sender again, per event, replaces only its own
        $this->at('2026-11-04 07:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 9], $this->repeat($a, $since));
        Notifier::send('account_banned_permanent', $owner, [], $this->repeat($a, $since));
        $this->assertCount(3, $this->rows($owner));
        $this->assertCount(1, $this->rows($other));
    }

    public function test_a_row_with_no_sender_and_a_row_from_a_sender_are_not_the_same_row(): void
    {
        $owner = $this->person();
        $sender = $this->person();
        $since = '2026-11-04 00:00:00';
        $this->at('2026-11-04 06:00:00');

        Notifier::send('account_banned', $owner, ['hours' => 5], ['replace' => ['since' => $since]]);
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($sender, $since));
        $this->assertCount(2, $this->rows($owner));

        $this->at('2026-11-04 07:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 8], ['replace' => ['since' => $since]]);
        $rows = $this->rows($owner);
        $this->assertCount(2, $rows, 'no sender replaces the row with no sender');
        $this->assertNull($rows[0]->from_user_id);
        $this->assertStringContainsString('8 hours', $rows[0]->content);
        $this->assertStringContainsString('5 hours', $rows[1]->content, "the sender's row is not touched");
    }

    public function test_an_old_row_that_carries_no_event_is_never_replaced(): void
    {
        $owner = $this->person();
        $sender = $this->person();
        $this->at('2026-11-04 06:00:00');
        DB::table('official_messages')->insert([
            'user_id' => $owner->id, 'type' => 1, 'title' => 'old', 'content' => 'a row from before kind existed', 'from_user_id' => $sender->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($sender, '2026-11-04 00:00:00'));

        $this->assertCount(2, $this->rows($owner));
        $this->assertSame('a row from before kind existed', $this->rows($owner)[0]->content);
    }

    public function test_without_replace_every_send_is_a_row_and_a_new_notice_as_before(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $this->at('2026-11-04 06:00:00');

        Notifier::send('account_banned', $owner, ['hours' => 5], ['fromUserId' => $visitor->id]);
        Notifier::send('account_banned', $owner, ['hours' => 5], ['fromUserId' => $visitor->id]);

        $this->assertCount(2, $this->rows($owner));
        foreach ($this->notices() as $notice) {
            $this->assertSame(['type' => 'official-messages', 'counter' => 1], $notice, 'the payload of a plain send did not change');
        }
        $this->assertCount(2, $this->notices());
    }

    public function test_a_null_replace_is_no_replace_for_a_caller_that_decides_at_run_time(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $this->at('2026-11-04 06:00:00');

        Notifier::send('account_banned', $owner, ['hours' => 5], ['fromUserId' => $visitor->id, 'replace' => null]);
        Notifier::send('account_banned', $owner, ['hours' => 5], ['fromUserId' => $visitor->id, 'replace' => null]);

        $this->assertCount(2, $this->rows($owner));
    }

    public function test_the_row_takes_the_new_picture_and_data_and_forgets_the_old_ones(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since, ['image' => 'old/avatar.png', 'data' => ['user_id' => '1', 'shown' => 'old']]));
        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since, ['image' => 'new/avatar.png', 'data' => ['user_id' => '1']]));

        $row = $this->rows($owner)[0];
        $this->assertSame('new/avatar.png', $row->img);
        $this->assertSame(['user_id' => '1'], json_decode((string) $row->data, true), 'the data is the new one, not merged with the old');

        $this->at('2026-11-04 12:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));

        $row = $this->rows($owner)[0];
        $this->assertNull($row->img, 'a notice with no picture has none, the old one does not outlive its text');
        $this->assertNull($row->data);
        $this->assertCount(1, $this->rows($owner));
    }

    public function test_a_row_counted_read_by_the_old_seen_until_moment_counts_again_when_it_is_replaced(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));
        DB::table('user_counters')->insert(['user_id' => $owner->id, 'type' => 'system_message', 'date' => '2026-11-04 08:00:00', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $this->badge($owner), 'older than the old seen-until moment: read');

        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, $since));

        $this->assertSame(1, $this->badge($owner), 'dated 11:00 it is after the moment: unread');
        $this->assertSame(1, $this->lastNotice()['counter'], 'it had counted as read, so it counts again');
        $this->assertTrue($this->lastNotice()['updated']);
    }

    public function test_the_push_of_an_updated_row_carries_the_id_of_that_row(): void
    {
        $push = $this->recordingPush();
        $owner = $this->person(['notification_id' => 'tok-owner', 'is_logout' => 0]);
        $visitor = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $since));
        $this->at('2026-11-04 11:00:00');
        $result = Notifier::send('account_banned', $owner, ['hours' => 7], $this->repeat($visitor, $since));

        $id = (int) $this->rows($owner)[0]->id;
        $this->assertCount(2, $push->sent, 'a visit again is another notification on the phone');
        $this->assertSame((string) $id, $push->sent[0]['data']['official_message_id']);
        $this->assertSame((string) $id, $push->sent[1]['data']['official_message_id'], 'the same row id: the app opens that row');
        $this->assertStringContainsString('7 hours', $push->sent[1]['body']);
        $this->assertSame(1, $result['push']);
        $this->assertCount(1, $this->rows($owner));
    }

    public function test_a_list_of_people_each_replaces_their_own_row_and_the_push_names_no_row(): void
    {
        $push = $this->recordingPush();
        $a = $this->person(['notification_id' => 'tok-a', 'is_logout' => 0]);
        $b = $this->person(['notification_id' => 'tok-b', 'is_logout' => 0]);
        $sender = $this->person();
        $since = '2026-11-04 00:00:00';

        $this->at('2026-11-04 06:00:00');
        Notifier::send('account_banned', $a, ['hours' => 5], $this->repeat($sender, $since));
        $this->at('2026-11-04 11:00:00');
        Notifier::send('account_banned', [$a, $b], ['hours' => 7], $this->repeat($sender, $since));

        $this->assertCount(1, $this->rows($a), 'A had it: updated');
        $this->assertCount(1, $this->rows($b), 'B did not: new');
        $this->assertStringContainsString('7 hours', $this->rows($a)[0]->content);
        $this->assertStringContainsString('7 hours', $this->rows($b)[0]->content);
        $this->assertArrayNotHasKey('official_message_id', $push->sent[1]['data'], 'one push for two people cannot name one row');
        $byUser = [];
        foreach ($this->notices() as $notice) {
            $byUser[] = $notice;
        }
        $this->assertCount(3, $byUser);
        $this->assertSame(['type' => 'official-messages', 'counter' => 0, 'updated' => true, 'official_message_id' => (int) $this->rows($a)[0]->id], $byUser[1]);
        $this->assertSame(['type' => 'official-messages', 'counter' => 1], $byUser[2]);
    }

    public function test_since_may_be_a_carbon_in_any_timezone_a_date_string_or_a_unix_time(): void
    {
        $owner = $this->person();
        $visitor = $this->person();
        $rowAt = Carbon::parse('2026-11-04 05:30:00');
        $this->travelTo($rowAt);
        Notifier::send('account_banned', $owner, ['hours' => 1], $this->repeat($visitor, $rowAt->copy()->subDay()));
        $this->assertCount(1, $this->rows($owner));

        $this->travelTo($rowAt->copy()->addMinute());
        // half an hour before the row, written in another timezone (and as an immutable date): it is still the same instant
        Notifier::send('account_banned', $owner, ['hours' => 2], $this->repeat($visitor, new \DateTimeImmutable($rowAt->copy()->subMinutes(30)->setTimezone('Asia/Riyadh')->toIso8601String())));
        $this->assertCount(1, $this->rows($owner), 'the instant is before the row: replaced');

        $this->travelTo($rowAt->copy()->addMinutes(2));
        Notifier::send('account_banned', $owner, ['hours' => 3], $this->repeat($visitor, $rowAt->copy()->addMinutes(3)->setTimezone('Asia/Riyadh')));
        $this->assertCount(2, $this->rows($owner), 'the instant is after the row, whatever the timezone it is written in: a new row');

        $this->travelTo($rowAt->copy()->addMinutes(4));
        Notifier::send('account_banned', $owner, ['hours' => 4], $this->repeat($visitor, $rowAt->copy()->addMinutes(2)->getTimestamp()));
        $this->assertCount(2, $this->rows($owner), 'a unix time works');

        Notifier::send('account_banned', $owner, ['hours' => 5], $this->repeat($visitor, $rowAt->copy()->addMinutes(2)->toDateTimeString()));
        $this->assertCount(2, $this->rows($owner), 'a date string works');
    }

    public function test_a_wrong_replace_is_refused_in_every_state_not_only_when_something_is_sent(): void
    {
        $owner = $this->person();

        foreach ([[], ['since' => ''], ['since' => 'not a date'], ['since' => 1.5], ['since' => null], true, 'yesterday', ['from_user_id' => 3]] as $wrong) {
            try {
                // an event that does not exist would be skipped, and with no recipient nothing would be sent: the option is still checked
                Notifier::send('no_such_event', $owner, [], ['replace' => $wrong]);
                $this->fail('a replace of ' . json_encode($wrong) . ' was accepted');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertCount(0, $this->rows($owner));
    }
}
