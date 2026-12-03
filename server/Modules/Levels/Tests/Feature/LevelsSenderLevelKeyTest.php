<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The identity row draws "Lv.N": the number comes from `level.sender_level` of the user cards (user_v1) and of my-data, beside the image.
 */
class LevelsSenderLevelKeyTest extends TestCase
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

        DB::table('level_tiers')->where('type', 2)->delete();
        foreach ([1 => 0, 2 => 100, 3 => 1000] as $level => $exp) {
            DB::table('level_tiers')->insert([
                'type' => 2, 'level' => $level, 'exp' => $exp, 'img' => "levels/s{$level}.png",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::flush();
    }

    private function userAtLevel(int $level): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['sender_level' => $level]);

        return $user->fresh();
    }

    public function test_the_user_card_carries_the_sender_level_number_beside_the_image(): void
    {
        $viewer = User::factory()->create();
        $a = $this->userAtLevel(2);
        $b = $this->userAtLevel(3);
        Sanctum::actingAs($viewer);

        $rows = collect($this->getJson("api/users/details?users_ids={$a->id},{$b->id}")->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(2, $rows[$a->id]['level']['sender_level']);
        $this->assertSame(3, $rows[$b->id]['level']['sender_level']);
        $this->assertSame('levels/s2.png', $rows[$a->id]['level']['sender_img']);
    }

    public function test_a_user_without_a_sender_level_answers_zero(): void
    {
        $viewer = User::factory()->create();
        $plain = User::factory()->create();
        DB::table('users')->where('id', $plain->id)->update(['sender_level' => 0]);
        Sanctum::actingAs($viewer);

        $row = $this->getJson("api/users/details?users_ids={$plain->id}")->assertOk()->json('data.0');

        $this->assertSame(0, $row['level']['sender_level']);
    }

    public function test_my_data_carries_the_same_number(): void
    {
        $me = $this->userAtLevel(3);
        Sanctum::actingAs($me);

        $this->assertSame(3, $this->getJson('api/my-data')->assertOk()->json('data.level.sender_level'));
    }

    public function test_the_queries_of_users_details_do_not_grow_with_the_number_of_users(): void
    {
        $viewer = User::factory()->create();
        Sanctum::actingAs($viewer);

        $few = [$this->userAtLevel(2)->id, $this->userAtLevel(3)->id];
        $many = $few;
        for ($i = 0; $i < 8; $i++) {
            $many[] = $this->userAtLevel(($i % 3) + 1)->id;
        }

        $levelQueries = function (array $ids): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('api/users/details?users_ids=' . implode(',', $ids))->assertOk();
            $n = count(array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'level_tiers')));
            DB::disableQueryLog();

            return $n;
        };

        $levelQueries($few); // warm what both calls share
        $this->assertGreaterThan(0, $levelQueries($few), 'the levels of the cards are read');
        $this->assertSame($levelQueries($few), $levelQueries($many), 'the level queries of users/details are the same for 2 and 10 users (one read per ladder, not one per user)');
    }
}
