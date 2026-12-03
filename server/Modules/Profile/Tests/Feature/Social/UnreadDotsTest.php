<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Events\UnreadCounterIndividual;
use App\Services\UserCounterServices;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Api\ProfileVisits;
use Modules\Profile\Social\Jobs\FollowJob;
use Tests\TestCase;

/**
 * The red dots of the follow lists (new followers, new friends, new visitors since the user last opened that list) are the social
 * feature's answer to the unread-counter registry (UnreadCounters), and a server without the
 * feature shows 0.
 */
final class UnreadDotsTest extends TestCase
{
    use DatabaseTransactions;

    private const SINCE = '2026-06-01 00:00:00';

    private function follow(User $from, User $to, string $at, int $status = 1): void
    {
        DB::table('follows')->insert(['user_id' => $from->id, 'followed_user_id' => $to->id, 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function befriend(User $a, User $b, string $at): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a->id, $b->id), 'user_b_id' => max($a->id, $b->id), 'created_at' => $at, 'updated_at' => $at]);
    }

    private function dot(User $user, string $type): int
    {
        return (int) (new UserCounterServices)->getCountByType($user, $type, self::SINCE);
    }

    public function test_the_dots_count_what_is_newer_than_the_last_look(): void
    {
        [$me, $newFan, $oldFan, $newFriend, $visitor, $oldVisitor] = User::factory()->count(6)->create()->all();
        $this->follow($newFan, $me, '2026-07-01 10:00:00');
        $this->follow($oldFan, $me, '2026-05-01 10:00:00');
        $this->follow($me, $newFriend, '2026-07-02 10:00:00');
        $this->follow($newFriend, $me, '2026-07-03 10:00:00');
        $this->befriend($me, $newFriend, '2026-07-03 10:00:00');
        $this->befriend($me, $oldFan, '2026-05-03 10:00:00');
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $visitor->id, 'created_at' => '2026-07-04 10:00:00', 'updated_at' => '2026-07-04 10:00:00']);
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $oldVisitor->id, 'created_at' => '2026-05-04 10:00:00', 'updated_at' => '2026-05-04 10:00:00']);

        $this->assertSame(2, $this->dot($me, 'followeds'), 'the follows that point at me since then: the new fan and the new friend');
        $this->assertSame(1, $this->dot($me, 'friend'), 'the friendship made since then (the old one and the plain follows do not count)');
        $this->assertSame(1, $this->dot($me, 'visitor'));
        $this->assertSame(1, $this->dot($me, 'followers'), 'the follows I made since then (the type no list asks for today)');
        $this->assertSame(0, $this->dot($me, 'a_type_nobody_knows'));
    }

    /** the dot as my-data sends it: read from the person's own mark, whatever the mark is */
    private function newFollowersDot(User $user): int
    {
        return (int) (new UserCounterServices)->getUserCountsV2($user, ['followeds'])['followeds'];
    }

    public function test_a_new_follow_raises_the_dot_of_new_followers_and_the_dot_stays_up(): void
    {
        [$me, $first, $second] = User::factory()->count(3)->create()->all();

        $this->follow($first, $me, now()->toDateTimeString());
        (new FollowJob($first, $me))->handle();
        $this->assertSame(1, $this->newFollowersDot($me), 'the follow that was just made is the dot (the job moved the mark to now, so no follow was ever newer than it)');

        $this->follow($second, $me, now()->toDateTimeString());
        (new FollowJob($second, $me))->handle();
        $this->assertSame(2, $this->newFollowersDot($me), 'a second follower adds one: a follow does not move the mark');
    }

    public function test_a_follow_whose_job_runs_late_still_raises_the_dot(): void
    {
        [$me, $first, $second] = User::factory()->count(3)->create()->all();

        // the job waited half a minute in the queue: the mark is one second before the follow ROW, not before the moment the job ran
        $this->follow($first, $me, now()->subSeconds(30)->toDateTimeString());
        (new FollowJob($first, $me))->handle();
        $this->assertSame(1, $this->newFollowersDot($me), 'the follow made 30 seconds before its job ran is the dot');

        $this->follow($second, $me, now()->subSeconds(10)->toDateTimeString());
        (new FollowJob($second, $me))->handle();
        $this->assertSame(2, $this->newFollowersDot($me), 'a second follower adds one, though his job ran late too');
    }

    /** a person with one new follower, one follow of his own, one new friend and one new visitor, none of the four lists opened */
    private function aPersonWithOneNewOfEach(): User
    {
        [$me, $fan, $followed, $friend, $visitor] = User::factory()->count(5)->create()->all();
        foreach (['followeds', 'followers', 'friend', 'visitor'] as $type) {
            (new UserCounterServices)->UpgradeDateForType($me, $type, Carbon::parse(self::SINCE));
        }
        $this->follow($fan, $me, '2026-07-01 10:00:00');
        $this->follow($me, $followed, '2026-07-02 10:00:00');
        $this->befriend($me, $friend, '2026-07-03 10:00:00');
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $visitor->id, 'created_at' => '2026-07-04 10:00:00', 'updated_at' => '2026-07-04 10:00:00']);
        Sanctum::actingAs($me);

        return $me;
    }

    /** @return array{followeds:int,followers:int,friend:int,visitor:int} */
    private function dotsOf(User $me): array
    {
        return (new UserCounterServices)->getUserCountsV2($me, ['followeds', 'followers', 'friend', 'visitor']);
    }

    /** the four asks the app makes by itself on a push or a pull down of the menu page (RefreshSocialListsEvent): the first page of each list */
    public function test_the_lists_the_app_refreshes_by_itself_leave_every_dot_where_it_is(): void
    {
        $me = $this->aPersonWithOneNewOfEach();
        $one = ['followeds' => 1, 'followers' => 1, 'friend' => 1, 'visitor' => 1];
        $this->assertSame($one, $this->dotsOf($me), 'before anything is asked');

        $this->getJson('api/relations?keywords=&type=3&page=1&refresh=1')->assertOk();
        $this->assertSame($one, $this->dotsOf($me), 'the friends read with refresh=1');
        $this->getJson('api/relations?keywords=&type=2&page=1&refresh=1')->assertOk();
        $this->assertSame($one, $this->dotsOf($me), 'the people who follow me read with refresh=1');
        $this->getJson('api/relations?keywords=&type=1&page=1&refresh=1')->assertOk();
        $this->assertSame($one, $this->dotsOf($me), 'the people I follow read with refresh=1');
        $this->getJson('api/profile/visitors?keywords=&page=1&refresh=1')->assertOk();
        $this->assertSame($one, $this->dotsOf($me), 'the visitors read with refresh=1: nobody looked at any list, so no dot goes');
    }

    public function test_a_list_the_person_opens_clears_its_dot_when_the_refresh_flag_is_absent_or_off(): void
    {
        foreach ([null, '0', 'false'] as $refresh) {
            $me = $this->aPersonWithOneNewOfEach();
            $flag = $refresh === null ? '' : '&refresh=' . $refresh;
            $why = 'refresh=' . var_export($refresh, true);

            $this->getJson('api/relations?type=2' . $flag)->assertOk();
            $this->assertSame(['followeds' => 0, 'followers' => 1, 'friend' => 1, 'visitor' => 1], $this->dotsOf($me), "the people who follow me, $why");
            $this->getJson('api/relations?type=3' . $flag)->assertOk();
            $this->assertSame(['followeds' => 0, 'followers' => 1, 'friend' => 0, 'visitor' => 1], $this->dotsOf($me), "the friends, $why");
            $this->getJson('api/relations?type=1' . $flag)->assertOk();
            $this->assertSame(['followeds' => 0, 'followers' => 0, 'friend' => 0, 'visitor' => 1], $this->dotsOf($me), "the people I follow, $why");
            $this->getJson('api/profile/visitors?page=1' . $flag)->assertOk();
            $this->assertSame(['followeds' => 0, 'followers' => 0, 'friend' => 0, 'visitor' => 0], $this->dotsOf($me), "the visitors, $why");
        }
    }

    /** a visit rings the bell of the visited person, which needs the notification types of the feature to be there */
    private function plantTheVisitNotice(): void
    {
        Cache::flush();
        NotificationTypes::flush();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        NotificationTemplates::plant($defs, 'profile');
    }

    private function marksOf(User $user, string $type): int
    {
        return DB::table('user_counters')->where('user_id', $user->id)->where('type', $type)->count();
    }

    public function test_reading_another_persons_profile_leaves_my_visitors_dot_where_it_is(): void
    {
        $me = $this->aPersonWithOneNewOfEach();
        $other = User::factory()->create();

        $this->getJson('api/profile/get/' . $other->id)->assertOk();

        $this->assertSame(1, $this->dotsOf($me)['visitor'], 'only opening the visitors list moves the mark of the visitors dot (this read moved it to now)');
    }

    public function test_the_first_visitor_of_a_person_who_never_opened_a_list_is_his_dot_and_the_next_one_adds_one(): void
    {
        $this->plantTheVisitNotice();
        [$me, $first, $second] = User::factory()->count(3)->create()->all();
        $this->assertSame(0, $this->marksOf($me, 'visitor'), 'he never opened the list: no mark');

        app(ProfileVisits::class)->recordVisit($first, $me);
        $this->assertSame(1, $this->dotsOf($me)['visitor'], 'the first visit is the dot (with no mark my-data answered 0 and the dot the app raised died at its first refresh)');

        app(ProfileVisits::class)->recordVisit($second, $me);
        $this->assertSame(2, $this->dotsOf($me)['visitor'], 'a second visitor adds one: a visit does not move the mark');
    }

    public function test_a_visit_leaves_the_mark_the_person_already_has_where_it_was(): void
    {
        $this->plantTheVisitNotice();
        [$me, $visitor] = User::factory()->count(2)->create()->all();
        (new UserCounterServices)->UpgradeDateForType($me, 'visitor', Carbon::parse(self::SINCE));

        app(ProfileVisits::class)->recordVisit($visitor, $me);

        $this->assertSame(self::SINCE, (string) DB::table('user_counters')->where('user_id', $me->id)->where('type', 'visitor')->value('date'));
        $this->assertSame(1, $this->dotsOf($me)['visitor']);
    }

    /** the asker of a friend request is told when it is accepted, and sees the dot; the one who accepts knows */
    private function befriendByRequest(User $asker, User $accepter): void
    {
        Sanctum::actingAs($asker);
        $this->postJson('/api/friend-requests', ['user_id' => $accepter->id])->assertOk();
        $id = (int) DB::table('f_profile__friend_requests')->where('sender_id', $asker->id)->where('receiver_id', $accepter->id)->value('id');
        Sanctum::actingAs($accepter);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();
    }

    public function test_the_first_friend_of_the_person_who_asked_is_his_dot_and_the_one_who_accepted_has_none(): void
    {
        [$asker, $accepter, $another] = User::factory()->count(3)->create()->all();
        $this->assertSame(0, $this->marksOf($asker, 'friend'), 'he never opened the list: no mark');

        $this->befriendByRequest($asker, $accepter);
        $this->assertSame(1, $this->dotsOf($asker)['friend'], 'the friend he asked for is his dot (with no mark my-data answered 0 and the dot the app raised died at its first refresh)');
        $this->assertSame(0, $this->dotsOf($accepter)['friend'], 'the one who accepted is not told: no mark, no dot');

        $this->befriendByRequest($asker, $another);
        $this->assertSame(2, $this->dotsOf($asker)['friend'], 'a second friend adds one: a friendship does not move the mark');
    }

    public function test_a_friendship_leaves_the_mark_the_person_already_has_where_it_was(): void
    {
        [$asker, $accepter] = User::factory()->count(2)->create()->all();
        (new UserCounterServices)->UpgradeDateForType($asker, 'friend', Carbon::parse(self::SINCE));

        $this->befriendByRequest($asker, $accepter);

        $this->assertSame(self::SINCE, (string) DB::table('user_counters')->where('user_id', $asker->id)->where('type', 'friend')->value('date'));
        $this->assertSame(1, $this->dotsOf($asker)['friend']);
    }

    public function test_a_follow_leaves_the_mark_the_person_already_has_where_it_was(): void
    {
        [$me, $fan] = User::factory()->count(2)->create()->all();
        (new UserCounterServices)->UpgradeDateForType($me, 'followeds', Carbon::parse(self::SINCE));
        $this->follow($fan, $me, now()->toDateTimeString());

        (new FollowJob($fan, $me))->handle();

        $this->assertSame(self::SINCE, (string) DB::table('user_counters')->where('user_id', $me->id)->where('type', 'followeds')->value('date'));
        $this->assertSame(1, $this->newFollowersDot($me));
    }

    public function test_a_new_follow_sends_the_person_followed_one_realtime_event(): void
    {
        [$me, $fan] = User::factory()->count(2)->create()->all();
        $this->follow($fan, $me, now()->toDateTimeString());
        Event::fake([UnreadCounterIndividual::class]);

        (new FollowJob($fan, $me))->handle();

        $types = Event::dispatched(UnreadCounterIndividual::class)->map(fn (array $call) => $call[0]->type)->all();
        $this->assertSame(['follow'], array_values(array_intersect($types, ['follow', 'follower'])), 'one event for one follow: it raises the one dot of new followers (a second one raised a counter no card shows)');
    }

    public function test_opening_a_list_clears_the_dot_of_that_list_only(): void
    {
        [$me, $fan, $friend] = User::factory()->count(3)->create()->all();
        foreach (['followeds', 'followers', 'friend'] as $type) {
            (new UserCounterServices)->UpgradeDateForType($me, $type, Carbon::parse(self::SINCE));
        }
        $this->follow($fan, $me, '2026-07-01 10:00:00');
        $this->follow($me, $friend, '2026-07-02 10:00:00');
        $this->follow($friend, $me, '2026-07-03 10:00:00');
        $this->befriend($me, $friend, '2026-07-03 10:00:00');
        Sanctum::actingAs($me);
        $dots = fn (): array => (new UserCounterServices)->getUserCountsV2($me, ['followeds', 'followers', 'friend']);
        $this->assertSame(['followeds' => 2, 'followers' => 1, 'friend' => 1], $dots(), 'before any list is opened');

        $this->getJson('api/relations?type=2')->assertOk();
        $this->assertSame(['followeds' => 0, 'followers' => 1, 'friend' => 1], $dots(), 'the people who follow me: the new-followers dot goes, the friends dot stays');

        $this->getJson('api/relations?type=3')->assertOk();
        $this->assertSame(['followeds' => 0, 'followers' => 1, 'friend' => 0], $dots(), 'the friends');

        $this->getJson('api/relations?type=1')->assertOk();
        $this->assertSame(['followeds' => 0, 'followers' => 0, 'friend' => 0], $dots(), 'the people I follow');
    }

    public function test_following_each_other_is_not_a_friend(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $this->follow($me, $other, '2026-07-02 10:00:00');
        $this->follow($other, $me, '2026-07-03 10:00:00');

        $this->assertSame(0, $this->dot($me, 'friend'));
    }

    public function test_without_the_feature_every_dot_is_zero(): void
    {
        [$me, $other] = User::factory()->count(2)->create()->all();
        $this->follow($other, $me, '2026-07-01 10:00:00');
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $other->id, 'created_at' => '2026-07-04 10:00:00', 'updated_at' => '2026-07-04 10:00:00']);
        $this->assertTrue(app(\App\Support\Counters\UnreadCounters::class)->has('visitor'), 'the feature registers the counters');

        // a server without the feature: nobody registered the types
        $saved = new \ReflectionProperty(\App\Support\Counters\UnreadCounters::class, 'counters');
        $saved->setAccessible(true);
        $before = $saved->getValue();
        $copy = $before;
        foreach (['followeds', 'followers', 'friend', 'visitor'] as $type) {
            unset($copy[$type]);
        }
        $saved->setValue(null, $copy);
        try {
            foreach (['followeds', 'followers', 'friend', 'visitor'] as $type) {
                $this->assertSame(0, $this->dot($me, $type), $type);
            }
        } finally {
            $saved->setValue(null, $before);
        }
    }
}
