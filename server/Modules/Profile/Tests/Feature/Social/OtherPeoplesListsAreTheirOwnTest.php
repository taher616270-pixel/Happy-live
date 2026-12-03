<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * On another person's page I see only the people he follows; his followers, his visitors and his friends are his alone.
 * GET relations and GET profile/visitors take a `user_id`: another person's id gets his following (type 1) and a 403 for everything else.
 */
final class OtherPeoplesListsAreTheirOwnTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private User $visitor;
    private User $followed;
    private User $follower;
    private User $friend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        [$this->owner, $this->visitor, $this->followed, $this->follower, $this->friend] = User::factory()->count(5)->create()->all();
        foreach ([[$this->owner, $this->followed], [$this->follower, $this->owner], [$this->owner, $this->friend], [$this->friend, $this->owner]] as [$a, $b]) {
            DB::table('follows')->insert(['user_id' => $a->id, 'followed_user_id' => $b->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($this->owner->id, $this->friend->id), 'user_b_id' => max($this->owner->id, $this->friend->id), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ids(\Illuminate\Testing\TestResponse $r): array
    {
        return collect($r->json('data.data') ?? $r->json('data') ?? [])->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
    }

    public function test_a_visitor_gets_the_people_the_owner_follows_and_a_403_for_followers_friends_and_the_rest(): void
    {
        Sanctum::actingAs($this->visitor);

        $following = $this->getJson("/api/relations?type=1&user_id={$this->owner->id}")->assertOk();
        $this->assertSame([(int) $this->followed->id, (int) $this->friend->id], $this->ids($following));

        foreach ([2, 3, 4, 5, 6, 9] as $type) {
            $this->getJson("/api/relations?type={$type}&user_id={$this->owner->id}")->assertStatus(403);
        }
        $this->getJson("/api/profile/visitors?user_id={$this->owner->id}")->assertStatus(403);
        $this->getJson('/api/relations?type=1&user_id=abc')->assertStatus(422);
        $this->getJson('/api/relations?type=1&user_id=99999999')->assertStatus(404);
    }

    public function test_the_owner_sees_every_list_of_his_own_with_or_without_naming_himself(): void
    {
        Sanctum::actingAs($this->owner);

        foreach ([1 => [$this->followed, $this->friend], 2 => [$this->follower, $this->friend], 3 => [$this->friend]] as $type => $people) {
            $expected = collect($people)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
            $this->assertSame($expected, $this->ids($this->getJson("/api/relations?type={$type}")->assertOk()), "type {$type}");
            $this->assertSame($expected, $this->ids($this->getJson("/api/relations?type={$type}&user_id={$this->owner->id}")->assertOk()), "type {$type} naming himself");
        }
        $this->getJson("/api/profile/visitors?user_id={$this->owner->id}")->assertOk();
        $this->getJson('/api/profile/visitors')->assertOk();
    }

    public function test_the_chat_friends_of_the_signed_in_user_still_come_from_his_own_graph(): void
    {
        $friends = \App\Support\FeatureCalls::call('social.friends_of', null, (int) $this->owner->id);
        $this->assertSame([(int) $this->friend->id], $friends->pluck('users.id')->map(fn ($i) => (int) $i)->all());
    }

    /** kram, 2.0.6: an array where a single value belongs (`user_id[]=1`) was turned into text and answered 500 */
    public function test_an_array_where_a_single_value_belongs_is_a_422_not_a_500(): void
    {
        Sanctum::actingAs($this->visitor);

        foreach (['/api/relations?type=1&user_id[]=1', '/api/relations?type=1&user_id[a]=1', '/api/relations?type[]=2', '/api/relations?type=1&keywords[]=x', '/api/profile/visitors?user_id[]=1', '/api/profile/visitors?user_id[a]=1'] as $url) {
            $this->getJson($url)->assertStatus(422);
        }
    }

    /** the followers, friends and visitors numbers of another person are not sent either (the people he follows are) */
    public function test_the_numbers_of_followers_friends_and_visitors_of_another_person_are_not_sent_and_his_own_are(): void
    {
        // the app reads another person's page from users/{id} and its own numbers from my-data; profile/get/{id} is the profile's own read of a page
        Sanctum::actingAs($this->visitor);
        $other = $this->getJson("/api/users/{$this->owner->id}")->assertOk()->json('data');
        $this->assertArrayHasKey('number_of_followings', $other);
        foreach (['number_of_fans', 'number_of_friends', 'profile_visitors'] as $key) {
            $this->assertArrayNotHasKey($key, $other, "{$key} of another person");
        }

        $card = $this->getJson("/api/profile/get/{$this->owner->id}")->assertOk()->json('data');
        foreach (['number_of_fans', 'number_of_friends', 'profile_visitors'] as $key) {
            $this->assertArrayNotHasKey($key, $card, "{$key} on the page of another person");
        }

        Sanctum::actingAs($this->owner);
        $myData = $this->getJson('/api/my-data')->assertOk()->json('data');
        foreach (['number_of_fans', 'number_of_followings', 'number_of_friends', 'profile_visitors'] as $key) {
            $this->assertArrayHasKey($key, $myData, "{$key} of himself");
        }
    }
}
