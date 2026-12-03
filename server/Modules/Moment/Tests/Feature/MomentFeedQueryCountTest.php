<?php

namespace Modules\Moment\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The speed rule: the feed reads what its cards need (the author's profile, the follow and friendship of each author) once for the page, not once
 * for each card. Nine cards of nine authors cost the same number of statements as one card, with whatever features the install has: the VIP privileges
 * (`privileges_preload`) and the agency types (`user_types`) of the authors are read once for the page too, and a feature that is not installed adds nothing.
 */
class MomentFeedQueryCountTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        DB::table('app_features')->updateOrInsert(['slug' => 'moments'], ['name' => 'Moment Feature', 'status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\AppFeatureEnable::class,
            \Modules\Moment\Http\Middleware\CheckAllowedMoment::class,
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function moment(int $userId): int
    {
        $id = (int) DB::table('moment')->insertGetId(['user_id' => $userId, 'description' => 'm', 'created_at' => now(), 'updated_at' => now()]);
        app(\Modules\Moment\Services\MomentScores::class)->recount($id);

        return $id;
    }

    /** a friend, a followed person and a stranger each make the cards differ, so a per-card statement cannot hide behind equal rows */
    private function authorWith(int $viewerId, int $kind): int
    {
        $author = $this->appUser()->id;
        if ($kind % 3 === 0) {
            DB::table('follows')->insert(['user_id' => $viewerId, 'followed_user_id' => $author, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $author;
    }

    /** @return array{0: array<int,array>, 1: list<string>} the cards by id and the statements run to read the feed */
    private function readFeed(): array
    {
        Cache::flush();
        // the VIP privileges a process has read are kept for the rest of it: a request of its own starts without them, as the second request of one test does not
        $gate = 'Modules\Vip\Services\PrivilegeGate';
        if (class_exists($gate)) {
            app($gate)->forget();
        }
        // the same for what a feature notes about the users it has seen (the worn special ID is asked for the users noted so far and kept): a request of its own has seen none
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->getJson('/api/moments/feed')->assertOk();
        // the plumbing round the feed (the feature switch, the viewer's blocks, the ban and the device) is read from the cache or from the database as the
        // cache stands: it is not what a card adds, so it is not counted
        $queries = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => ! preg_match('/from `(app_features|social_blocks|ips|bans)`/', $q)));
        DB::disableQueryLog();

        return [collect($res->json('data.items') ?? $res->json('data'))->keyBy('id')->all(), $queries];
    }

    public function test_nine_cards_of_nine_authors_cost_the_statements_of_one_card(): void
    {
        $viewer = $this->appUser();
        Sanctum::actingAs($viewer);

        $first = $this->moment($this->authorWith($viewer->id, 0));
        $this->readFeed(); // the first request of a process asks for schema and settings the next ones do not: it is not what is counted
        [$cards, $one] = $this->readFeed();
        $this->assertArrayHasKey($first, $cards);

        for ($i = 1; $i <= 8; $i++) {
            $this->moment($this->authorWith($viewer->id, $i));
        }
        [$cards, $nine] = $this->readFeed();

        $this->assertCount(9, $cards);
        $this->assertSame(count($one), count($nine), "9 cards cost " . count($nine) . " statements, 1 card " . count($one) . ":\n" . implode("\n", $nine));
        $this->assertTrue($cards[$first]['user']['is_follow'], 'the followed author is marked');
    }

    public function test_the_vip_privileges_of_the_nine_authors_are_asked_once_with_the_page(): void
    {
        if (! \App\Support\UserPayload::has('privileges_preload')) {
            $this->markTestSkipped('needs the VIP feature');
        }
        $viewer = $this->appUser();
        Sanctum::actingAs($viewer);
        for ($i = 0; $i < 9; $i++) {
            $this->moment($this->authorWith($viewer->id, $i));
        }

        [$cards, $queries] = $this->readFeed();

        $this->assertCount(9, $cards);
        // the page asks the VIP feature for all its authors in the one preload (its two statements), not for each author when his card is drawn
        $vip = array_values(array_filter($queries, fn ($q) => str_contains($q, 'from `users_vips`')));
        $this->assertNotEmpty($vip, 'the feed asked the VIP feature for the privileges of its authors');
        $this->assertLessThanOrEqual(2, count($vip), 'the privileges of 9 authors cost ' . count($vip) . " statements:\n" . implode("\n", $vip));
    }

    public function test_the_feed_asks_the_user_types_key_to_load_what_it_reads_with_the_authors(): void
    {
        if (\App\Support\UserPayload::has('user_types')) {
            $this->markTestSkipped('the agencies feature is installed: its UserTypesPreloadTest covers its own preload');
        }
        $asked = 0;
        \App\Support\UserPayload::register('user_types', 'moment_test_probe', fn () => [], function () use (&$asked) {
            $asked++;
        });
        $viewer = $this->appUser();
        Sanctum::actingAs($viewer);
        $this->moment($this->authorWith($viewer->id, 1));

        $this->readFeed();

        $this->assertGreaterThanOrEqual(1, $asked, 'the authors are loaded with the user_types preload of whichever feature registered it');
    }

    public function test_the_flags_of_the_cards_are_still_right(): void
    {
        $viewer = $this->appUser();
        Sanctum::actingAs($viewer);
        $followed = $this->authorWith($viewer->id, 0);
        $stranger = $this->authorWith($viewer->id, 1);
        $friend = $this->appUser()->id;
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($viewer->id, $friend), 'user_b_id' => max($viewer->id, $friend), 'created_at' => now(), 'updated_at' => now()]);
        $ids = [$followed => $this->moment($followed), $stranger => $this->moment($stranger), $friend => $this->moment($friend)];

        [$cards] = $this->readFeed();

        $this->assertTrue($cards[$ids[$followed]]['user']['is_follow']);
        $this->assertFalse($cards[$ids[$stranger]]['user']['is_follow']);
        $this->assertFalse($cards[$ids[$stranger]]['user']['is_friend']);
        $this->assertTrue($cards[$ids[$friend]]['user']['is_friend']);
        $this->assertFalse($cards[$ids[$friend]]['user']['is_follow']);
    }

    public function test_a_friend_whose_id_is_smaller_than_the_viewers_is_marked_a_friend(): void
    {
        // a friendship is one row with the smaller id first: here the friend is created before the viewer, so the viewer is on the second side
        $friend = $this->appUser()->id;
        $viewer = $this->appUser();
        $stranger = $this->appUser()->id;
        $this->assertLessThan($viewer->id, $friend);
        Sanctum::actingAs($viewer);
        DB::table('f_profile__friendships')->insert(['user_a_id' => $friend, 'user_b_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [$friend => $this->moment($friend), $stranger => $this->moment($stranger)];

        [$cards] = $this->readFeed();

        $this->assertTrue($cards[$ids[$friend]]['user']['is_friend'], 'the friend with the smaller id');
        $this->assertFalse($cards[$ids[$stranger]]['user']['is_friend']);
    }

    /** an author with his own receiving and sending level, each a step of its ladder that carries an image */
    private function authorOfLevel(int $n): int
    {
        $receiver = 900 + $n;
        $sender = 950 + $n;
        DB::table('level_tiers')->insert([
            ['type' => 1, 'level' => $receiver, 'exp' => $receiver * 1000, 'img' => "recv-{$receiver}.png", 'created_at' => now(), 'updated_at' => now()],
            ['type' => 2, 'level' => $sender, 'exp' => $sender * 1000, 'img' => "send-{$sender}.png", 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $this->appUser(['received_level' => $receiver, 'sender_level' => $sender])->id;
    }

    public function test_the_level_badges_of_nine_authors_come_with_the_page_and_are_each_their_own(): void
    {
        if (! \App\Support\UserPayload::has('level_badges') || ! \App\Support\FeatureCalls::has('levels.user_badge_image')) {
            $this->markTestSkipped('needs the levels feature');
        }
        $viewer = $this->appUser();
        Sanctum::actingAs($viewer);

        $first = $this->authorOfLevel(0);
        $firstMoment = $this->moment($first);
        $this->readFeed();
        [$cards, $one] = $this->readFeed();
        $this->assertSame('recv-900.png', $cards[$firstMoment]['user']['receiver_img']);

        $authors = [$first => $firstMoment];
        for ($i = 1; $i <= 8; $i++) {
            $author = $this->authorOfLevel($i);
            $authors[$author] = $this->moment($author);
        }
        [$cards, $nine] = $this->readFeed();

        $this->assertCount(9, $cards);
        foreach ($authors as $author => $momentId) {
            $level = (int) DB::table('users')->where('id', $author)->value('received_level');
            $this->assertSame("recv-{$level}.png", $cards[$momentId]['user']['receiver_img'], 'the badge of his own receiving level');
            $this->assertSame('send-' . ($level + 50) . '.png', $cards[$momentId]['user']['sender_img'], 'the badge of his own sending level');
        }
        $this->assertSame(count($one), count($nine), '9 authors of 9 levels cost ' . count($nine) . ' statements, 1 author ' . count($one) . ":\n" . implode("\n", $nine));
    }
}
