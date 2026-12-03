<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\Social\Jobs\FollowJob;
use Modules\Profile\Social\Repositories\FollowRepository;
use Tests\TestCase;

/**
 * Two follow taps at the same moment: one row, the right numbers on both profiles, and the person is told once. The loser of the race
 * looked for the row before the winner wrote it (here: a repository that never finds it), so it meets the unique key of the pair. And when
 * an unfollow takes the winner's row before the loser reads it, the loser writes its own instead of answering with a row it does not have.
 */
final class FollowTapsRaceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_tap_that_loses_the_race_finds_the_row_and_tells_nobody(): void
    {
        Bus::fake([FollowJob::class]);
        [$me, $star] = User::factory()->count(2)->create()->all();
        DB::table('follows')->insert(['user_id' => $me->id, 'followed_user_id' => $star->id, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->app->instance(FollowRepository::class, new class extends FollowRepository {
            public function findFollow($userId, $followedUserId)
            {
                return null;
            }
        });
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->where('followed_user_id', $star->id)->count());
        Bus::assertNotDispatched(FollowJob::class);
        $this->assertSame([0, 1, 0], $this->numbers($me));
        $this->assertSame([1, 0, 0], $this->numbers($star));
    }

    public function test_the_tap_that_wins_tells_the_person_once(): void
    {
        Bus::fake([FollowJob::class]);
        [$me, $star] = User::factory()->count(2)->create()->all();
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk();
        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk();

        Bus::assertDispatchedTimes(FollowJob::class, 1);
        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->count());
    }

    public function test_the_tap_whose_row_is_gone_again_when_it_reads_it_writes_its_own(): void
    {
        Bus::fake([FollowJob::class]);
        [$me, $star] = User::factory()->count(2)->create()->all();
        $race = $this->theLosingTapFindsTheRowGone($me, $star, 1);
        Sanctum::actingAs($me);

        $this->postJson('/api/relations/follow', ['user_id' => $star->id])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(1, $race->lost, 'the shape of the race happened once');
        $this->assertSame(1, DB::table('follows')->where('user_id', $me->id)->where('followed_user_id', $star->id)->where('status', 1)->count());
        Bus::assertDispatchedTimes(FollowJob::class, 1);
        $this->assertSame([0, 1, 0], $this->numbers($me));
        $this->assertSame([1, 0, 0], $this->numbers($star));
    }

    public function test_a_tap_that_loses_every_time_gives_up_after_three_writes_with_the_refusal_of_the_key(): void
    {
        [$me, $star] = User::factory()->count(2)->create()->all();
        $race = $this->theLosingTapFindsTheRowGone($me, $star, 10);

        try {
            (new FollowRepository())->createFollow(['user_id' => $me->id, 'followed_user_id' => $star->id, 'status' => 1]);
            $this->fail('a follow that never found its row and never wrote it must not answer as if it had');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1] ?? null);
        }

        $this->assertSame(3, $race->lost, 'three writes, three refusals, then it stops');
    }

    public function test_an_error_that_is_not_the_unique_key_goes_up_at_once_and_is_not_written_again(): void
    {
        [$me, $star] = User::factory()->count(2)->create()->all();
        $writes = 0;
        DB::beforeExecuting(function (string $query) use (&$writes) {
            if (preg_match('/^insert into `follows`/i', $query)) {
                $writes++;
            }
        });

        try {
            (new FollowRepository())->createFollow(['user_id' => $me->id, 'followed_user_id' => $star->id, 'status' => 1, 'no_such_column' => 1]);
            $this->fail('an unknown column is not a race');
        } catch (QueryException $e) {
            $this->assertNotSame(1062, $e->errorInfo[1] ?? null);
        }

        $this->assertSame(1, $writes);
    }

    /**
     * The shape that broke: another tap writes the pair's row between this tap's look and its write, so the write meets the unique key,
     * and an unfollow takes that row away again before this tap reads it. Each statement is met on its way to the database: the write of
     * the pair finds the row of the other tap already there, the read that follows its refusal finds the row gone. $times is how many times
     * in a row the tap loses (the first time only, or every time); $race->lost counts them.
     */
    private function theLosingTapFindsTheRowGone(User $me, User $star, int $times): \stdClass
    {
        $race = new \stdClass();
        $race->lost = 0;
        $race->refused = false;
        $race->inside = false;
        DB::beforeExecuting(function (string $query) use ($race, $me, $star, $times) {
            if ($race->inside) {
                return;
            }
            $race->inside = true;
            try {
                $pair = ['user_id' => $me->id, 'followed_user_id' => $star->id];
                if (preg_match('/^insert into `follows`/i', $query) && $race->lost < $times) {
                    DB::table('follows')->insert($pair + ['status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $race->refused = true;
                } elseif ($race->refused && preg_match('/^select .* from `follows`/i', $query)) {
                    DB::table('follows')->where($pair)->delete();
                    $race->refused = false;
                    $race->lost++;
                }
            } finally {
                $race->inside = false;
            }
        });

        return $race;
    }

    /** @return array{0:int,1:int,2:int} fans, followings, friends */
    private function numbers(User $u): array
    {
        $r = DB::table('users')->where('id', $u->id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

        return [(int) $r->number_of_fans, (int) $r->number_of_followings, (int) $r->number_of_friends];
    }
}
