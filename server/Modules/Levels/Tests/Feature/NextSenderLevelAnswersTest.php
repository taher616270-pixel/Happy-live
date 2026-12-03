<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * The wealth level a user counts to is told in three places: the level card (GET user-levels), the bar of the gift sheet (GET users/level) and the level part
 * of my data (GET my-data), which the app's older level page shows as "next to level N" (MyDataModel.level.nextSenderLevel). The card and the bar say level 1
 * to a new account (level 0 has no row on the ladder) and the top level itself to a user at the top; my data said 0 to both, because it asked a helper that
 * found no row above them. Its "share of the gap still to earn" counted the user's exp from an attribute no user has (sender_exp), so it was 0 exp for
 * everybody (more than 100% for anyone who had earned something, and 0% for a new account), and the gap itself started at 0 for everybody because my data
 * loads the user's level without its exp. One rule now, and these tests hold the three answers together.
 */
final class NextSenderLevelAnswersTest extends TestCase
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

        // two different ladders, so a question asked of the wrong one gets another answer: wealth (type 2) tops at level 3, charm (type 1) at level 4
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([2 => [1 => 100, 2 => 300, 3 => 900], 1 => [1 => 200, 2 => 700, 3 => 1500, 4 => 2500]] as $type => $steps) {
            foreach ($steps as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        LevelTier::flushLevelCaches();
    }

    /** @return array<string,array{array<string,int>,int,float}> the user's columns, the level the three answers count to, the share of the gap that is still to earn */
    public static function theWealthOfAUser(): array
    {
        return [
            'a new account at level 0' => [['total_diamond_send' => 0, 'sender_level' => 0], 1, 1.0],
            'level 0 with some exp' => [['total_diamond_send' => 40, 'sender_level' => 0], 1, 0.6],
            'level 1' => [['total_diamond_send' => 150, 'sender_level' => 1], 2, 0.75],
            'level 2, a share that does not end' => [['total_diamond_send' => 500, 'sender_level' => 2], 3, 0.67],
            'the top of the ladder' => [['total_diamond_send' => 950, 'sender_level' => 3], 3, 0.0],
        ];
    }

    /** @return array{0:array,1:array,2:array} the level card's, the bar's and my data's level answers of the user */
    private function answers(User $user): array
    {
        Sanctum::actingAs($user);
        $card = $this->getJson('api/user-levels')->assertOk()->json('data.gift_level');
        $bar = $this->getJson('api/users/level')->assertOk()->json('data');

        return [$card, $bar, $this->myData($user->fresh())];
    }

    private function myData(User $user): array
    {
        Sanctum::actingAs($user);
        $level = $this->getJson('api/my-data')->assertOk()->json('data.level');
        $this->assertIsArray($level, 'my data carries the level part');

        return $level;
    }

    /** @dataProvider theWealthOfAUser */
    public function test_my_data_counts_to_the_level_the_card_and_the_bar_count_to(array $columns, int $nextLevel, float $share): void
    {
        [$card, $bar, $myData] = $this->answers(User::factory()->create($columns));

        $this->assertSame($nextLevel, $card['next_sender_level'], 'the level card');
        $this->assertSame($nextLevel, $bar['next_sender_level'], 'the bar of the gift sheet');
        $this->assertSame($nextLevel, $myData['next_sender_level'], 'my data');
        $this->assertSame($columns['sender_level'], $myData['sender_level'], 'the level he holds is not the one he counts to');
    }

    /** @dataProvider theWealthOfAUser */
    public function test_my_data_says_what_share_of_the_gap_to_the_next_level_is_still_to_earn(array $columns, int $nextLevel, float $share): void
    {
        $myData = $this->myData(User::factory()->create($columns));

        $this->assertEquals($share, $myData['remaining_to_next_level']);
    }

    public function test_a_stored_level_behind_the_exp_has_nothing_left_to_earn_not_a_negative_share(): void
    {
        // the level is set again when he opens the level screens; my data does not: 350 exp is past the 300 of level 2 while the stored level is still 1
        $myData = $this->myData(User::factory()->create(['total_diamond_send' => 350, 'sender_level' => 1]));

        $this->assertSame([1, 2], [$myData['sender_level'], $myData['next_sender_level']]);
        $this->assertEquals(0.0, $myData['remaining_to_next_level']);
    }

    public function test_a_stored_level_ahead_of_the_exp_has_all_of_the_gap_left_not_more(): void
    {
        // the admin raised a step and nobody has opened a level screen since: 100 exp, stored level 2 (which starts at 300)
        $myData = $this->myData(User::factory()->create(['total_diamond_send' => 100, 'sender_level' => 2]));

        $this->assertSame([2, 3], [$myData['sender_level'], $myData['next_sender_level']]);
        $this->assertEquals(1.0, $myData['remaining_to_next_level']);
    }

    public function test_a_server_with_no_wealth_ladder_answers_zero_not_an_error(): void
    {
        DB::table('level_tiers')->where('type', 2)->delete();
        LevelTier::flushLevelCaches();

        $myData = $this->myData(User::factory()->create(['total_diamond_send' => 40, 'sender_level' => 0]));

        $this->assertSame([0, 0], [$myData['sender_level'], $myData['next_sender_level']]);
        $this->assertEquals(0.0, $myData['remaining_to_next_level']);
    }
}
