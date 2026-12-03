<?php

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The app's charm (receiver) level card reads "next level" from the my-data
 * singleton (bottom_card.dart: MyDataModel.getInstance().level?.nextReciverLevel),
 * and LevelModel parses it from level.receiver_level / level.next_receiver_level.
 * my-data never sent either, so the card always said 0.
 *
 * The numbers must be the same ones user-levels puts in gift_level.
 */
class MyDataReceiverLevelTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        DB::table('level_tiers')->where('type', 1)->delete();
        foreach ([1 => 0, 2 => 1_000_000_000, 3 => 2_000_000_000] as $level => $exp) {
            DB::table('level_tiers')->insert([
                'type' => 1, 'level' => $level, 'exp' => $exp, 'img' => "levels/r{$level}.png",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::flush();
    }

    /** @return array{0:array,1:array} [my-data level, user-levels gift_level] */
    private function bothEndpoints(User $user): array
    {
        Sanctum::actingAs($user);

        // user-levels first: it corrects the stored level against the ladder,
        // and my-data must then report that same level.
        $giftLevel = $this->getJson('api/user-levels')->assertOk()->json('data.gift_level');

        Sanctum::actingAs($user->fresh());
        $myDataLevel = $this->getJson('api/my-data')->assertOk()->json('data.level');
        $this->assertIsArray($myDataLevel);

        return [$myDataLevel, $giftLevel];
    }

    public function test_my_data_sends_the_receiver_level_and_the_next_one(): void
    {
        $user = User::factory()->create(['total_diamond_received' => 0]);

        [$myData, $giftLevel] = $this->bothEndpoints($user);

        $this->assertSame(1, $giftLevel['receiver_level']);
        $this->assertSame(2, $giftLevel['next_receiver_level']);
        $this->assertSame($giftLevel['receiver_level'], $myData['receiver_level'] ?? null);
        $this->assertSame($giftLevel['next_receiver_level'], $myData['next_receiver_level'] ?? null);
    }

    public function test_at_the_top_of_the_ladder_next_is_the_top_level_like_user_levels(): void
    {
        $user = User::factory()->create(['total_diamond_received' => 100_000_000_000_000]);

        [$myData, $giftLevel] = $this->bothEndpoints($user);

        $this->assertSame(3, $giftLevel['receiver_level']);
        $this->assertSame(3, $giftLevel['next_receiver_level']);
        $this->assertSame($giftLevel['receiver_level'], $myData['receiver_level'] ?? null);
        $this->assertSame($giftLevel['next_receiver_level'], $myData['next_receiver_level'] ?? null);
    }
}
