<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use App\Support\NullRelations\NullRelations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The social feature does not lean on any other feature: with the relations of every other feature taken off the user model (what
 * a server without chat, VIP, special ids, the bag... has) every list, the visitors, the people-I-may-know and the following
 * screen still answer, with the other features' parts empty and no trace of them in the answer.
 */
final class SocialStandsAloneTest extends TestCase
{
    use DatabaseTransactions;

    private const OWN = ['followers', 'following', 'followerss', 'followedByAuthUser', 'followerByAuthUser', 'profileVisits'];

    /** @var array<string, \Closure> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->putTheOtherFeaturesBack();
        parent::tearDown();
    }

    /** takes every relation another feature registered off the user model, then lets the base put its "nothing related" ones */
    private function takeTheOtherFeaturesOff(): array
    {
        $prop = new \ReflectionProperty(Model::class, 'relationResolvers');
        $all = $prop->getValue();
        $this->saved = $all[User::class] ?? [];
        $left = [];
        foreach ($this->saved as $name => $resolver) {
            if (in_array($name, self::OWN, true)) {
                $left[$name] = $resolver;
            }
        }
        $all[User::class] = $left;
        $prop->setValue(null, $all);
        NullRelations::register();

        return array_diff(array_keys($this->saved), self::OWN);
    }

    private function putTheOtherFeaturesBack(): void
    {
        if ($this->saved === []) {
            return;
        }
        $prop = new \ReflectionProperty(Model::class, 'relationResolvers');
        $all = $prop->getValue();
        $all[User::class] = $this->saved;
        $prop->setValue(null, $all);
        $this->saved = [];
    }

    private function follow(int $a, int $b): void
    {
        DB::table('follows')->insert(['user_id' => $a, 'followed_user_id' => $b, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_every_screen_answers_with_the_other_features_off(): void
    {
        [$me, $friend, $star, $fan, $visitor] = User::factory()->count(5)->create(['is_logout' => 0])->all();
        $this->follow($me->id, $friend->id);
        $this->follow($friend->id, $me->id);
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($me->id, $friend->id), 'user_b_id' => max($me->id, $friend->id), 'created_at' => now(), 'updated_at' => now()]);
        $this->follow($me->id, $star->id);
        $this->follow($fan->id, $me->id);
        DB::table('profile_visitors')->insert(['user_id' => $me->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);

        $off = $this->takeTheOtherFeaturesOff();
        $this->assertContains('chatRoomsAsUser', $off, 'the test would prove nothing if the chat relations were not there to take off');
        $this->assertInstanceOf(\App\Support\NullRelations\NullRelation::class, (new User)->chatRoomsAsUser());
        Sanctum::actingAs($me);

        $ids = fn (string $uri): array => collect($this->getJson($uri)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$friend->id, $star->id])->sort()->values()->all(), $ids('/api/relations?type=1'));
        $this->assertSame(collect([$friend->id, $fan->id])->sort()->values()->all(), $ids('/api/relations?type=2'));
        $this->assertSame([$friend->id], $ids('/api/relations?type=3'));
        $this->assertSame([$visitor->id], $ids('/api/profile/visitors'));

        $row = collect($this->getJson('/api/relations?type=1')->json('data'))->firstWhere('id', $friend->id);
        $this->assertArrayNotHasKey('chat_id', $row, 'the chat adds its own fields to a row, the profile does not draw them');
        $this->assertArrayNotHasKey('unread_messages_count', $row);
        $this->assertTrue($row['is_follow']);
    }

    public function test_follow_and_unfollow_need_nobody_else(): void
    {
        [$me, $star] = User::factory()->count(2)->create(['is_logout' => 0])->all();
        $this->takeTheOtherFeaturesOff();
        Sanctum::actingAs($me);
        \Illuminate\Support\Facades\Bus::fake();

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk();
        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->count());
        $this->postJson('/api/relations/un-follow', ['user_id' => $star->id])->assertOk();
        $this->assertSame(0, DB::table('follows')->where('user_id', $me->id)->count());
    }
}
