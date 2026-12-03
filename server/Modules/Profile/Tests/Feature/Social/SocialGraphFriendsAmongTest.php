<?php

namespace Modules\Profile\Tests\Feature\Social;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Api\NullSocialGraph;
use Modules\Profile\Social\Services\EloquentSocialGraph;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * friendsAmong: of a page of ids, the viewer's friends, whichever side of the friendship row the viewer is on, in a fixed number of statements.
 */
class SocialGraphFriendsAmongTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private function befriend(int $a, int $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a, $b), 'user_b_id' => max($a, $b), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_only_the_friends_among_the_ids_whichever_side_the_viewer_is_on(): void
    {
        $viewer = $this->appUser()->id;
        $lower = $this->appUser()->id;
        $stranger = $this->appUser()->id;
        $higher = $this->appUser()->id;
        $outside = $this->appUser()->id; // a friend, but not on the page
        foreach ([$lower, $higher, $outside] as $friend) {
            $this->befriend($viewer, $friend);
        }
        $this->befriend($stranger, $lower); // a friend of someone else

        $graph = new EloquentSocialGraph();
        $found = $graph->friendsAmong($viewer, [$lower, $stranger, $higher]);

        sort($found);
        $expected = [$lower, $higher];
        sort($expected);
        $this->assertSame($expected, $found);
        $this->assertSame([$lower, $higher], array_values(array_intersect([$lower, $higher], $found)));
    }

    public function test_an_empty_page_or_no_viewer_asks_nothing(): void
    {
        DB::enableQueryLog();
        $graph = new EloquentSocialGraph();
        $this->assertSame([], $graph->friendsAmong(5, []));
        $this->assertSame([], $graph->friendsAmong(0, [1, 2]));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame([], (new NullSocialGraph())->friendsAmong(5, [1, 2]));
    }

    public function test_a_page_of_thirty_costs_two_statements(): void
    {
        $viewer = $this->appUser()->id;
        $ids = [];
        for ($i = 0; $i < 30; $i++) {
            $ids[] = $friend = $this->appUser()->id;
            if ($i % 2 === 0) {
                $this->befriend($viewer, $friend);
            }
        }

        DB::enableQueryLog();
        $found = (new EloquentSocialGraph())->friendsAmong($viewer, $ids);
        $statements = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(15, $found);
        $this->assertSame(2, $statements);
    }
}
