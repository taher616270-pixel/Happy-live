<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * is_follow = the signed-in user follows this person, is_followed = this person follows the signed-in user, in every list. The lists
 * once sent them the other way round: a person I follow (and who does not follow me) came back as "not followed", so the app showed
 * "follow" next to someone I had already followed.
 */
final class PeopleListsFollowFlagsTest extends TestCase
{
    use DatabaseTransactions;

    private function follow(int $from, int $to): void
    {
        DB::table('follows')->insert(['user_id' => $from, 'followed_user_id' => $to, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function befriend(int $a, int $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a, $b), 'user_b_id' => max($a, $b), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function row(string $uri, int $id): array
    {
        $row = collect($this->getJson($uri)->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($row, "$uri has no row for $id");

        return $row;
    }

    public function test_the_people_i_follow_are_followed_even_when_they_do_not_follow_me_back(): void
    {
        [$me, $one, $mutual] = User::factory()->count(3)->create(['is_logout' => 0])->all();
        $this->follow($me->id, $one->id);
        $this->follow($me->id, $mutual->id);
        $this->follow($mutual->id, $me->id);
        Sanctum::actingAs($me);

        $r = $this->row('/api/relations?type=1', $one->id);
        $this->assertTrue($r['is_follow'], 'I follow him');
        $this->assertFalse($r['is_followed'], 'he does not follow me');

        $r = $this->row('/api/relations?type=1', $mutual->id);
        $this->assertTrue($r['is_follow']);
        $this->assertTrue($r['is_followed']);
    }

    public function test_my_followers_are_followed_only_when_i_follow_them_back(): void
    {
        [$me, $fan, $back] = User::factory()->count(3)->create(['is_logout' => 0])->all();
        $this->follow($fan->id, $me->id);
        $this->follow($back->id, $me->id);
        $this->follow($me->id, $back->id);
        Sanctum::actingAs($me);

        $r = $this->row('/api/relations?type=2', $fan->id);
        $this->assertFalse($r['is_follow'], 'I do not follow him back: the row says "follow back"');
        $this->assertTrue($r['is_followed'], 'he follows me');

        $r = $this->row('/api/relations?type=2', $back->id);
        $this->assertTrue($r['is_follow'], 'I follow him back: the row says "followed"');
        $this->assertTrue($r['is_followed']);
    }

    public function test_a_friend_i_do_not_follow_is_not_followed(): void
    {
        [$me, $friend] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        $this->befriend($me->id, $friend->id);
        Sanctum::actingAs($me);

        $r = $this->row('/api/relations?type=3', $friend->id);
        $this->assertFalse($r['is_follow']);
        $this->assertFalse($r['is_followed']);
    }

    public function test_the_flags_of_another_persons_following_list_are_read_for_me(): void
    {
        [$me, $other, $star, $stranger] = User::factory()->count(4)->create(['is_logout' => 0])->all();
        $this->follow($other->id, $star->id);
        $this->follow($other->id, $stranger->id);
        $this->follow($me->id, $star->id);
        Sanctum::actingAs($me);

        $this->assertTrue($this->row('/api/relations?type=1&user_id=' . $other->id, $star->id)['is_follow']);
        $this->assertFalse($this->row('/api/relations?type=1&user_id=' . $other->id, $stranger->id)['is_follow']);
    }

    public function test_the_visitors_carry_whether_i_follow_them(): void
    {
        [$me, $seen, $unseen] = User::factory()->count(3)->create(['is_logout' => 0])->all();
        foreach ([$seen, $unseen] as $v) {
            DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $v->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->follow($me->id, $seen->id);
        $this->follow($unseen->id, $me->id);
        Sanctum::actingAs($me);

        $this->assertTrue($this->row('/api/profile/visitors', $seen->id)['is_follow']);
        $this->assertFalse($this->row('/api/profile/visitors', $unseen->id)['is_follow'], 'he follows me, I do not follow him');
    }
}
