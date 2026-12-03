<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/** GET user-levels, GET users/level and GET levels/badges, the answers the app's levels screens and level bar read. */
final class LevelsApiShapeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1, 2] as $type) {
            foreach ([1 => 100, 2 => 300, 3 => 900] as $level => $exp) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "{$type}-{$level}.png"]);
            }
        }
        LevelTier::flushLevelCaches();
    }

    public function test_both_need_a_login(): void
    {
        $this->getJson('api/user-levels')->assertUnauthorized();
        $this->getJson('api/users/level')->assertUnauthorized();
    }

    public function test_the_level_bar_answers_the_keys_the_app_reads_and_the_remaining_exp_is_to_the_next_tier(): void
    {
        Sanctum::actingAs(User::factory()->create(['total_diamond_send' => 150, 'sender_level' => 1]));

        $data = $this->getJson('api/users/level')->assertOk()->json('data');

        $this->assertEqualsCanonicalizing(['receiver_img', 'sender_img', 'sender_level', 'next_sender_level', 'remaining_to_next_level', 'sender_per'], array_keys($data));
        $this->assertSame(1, $data['sender_level']);
        $this->assertEquals(150, $data['remaining_to_next_level'], '300 for level 2, 150 earned');
    }

    /** @return array<string,array{array<string,int>,int,int}> the user's columns, the level the bar counts to, the exp left to it (the ladder of setUp: 100, 300, 900) */
    public static function theBarOfAUser(): array
    {
        return [
            'in the middle of the ladder' => [['total_diamond_send' => 150, 'sender_level' => 1], 2, 150],
            'a new account at level 0' => [['total_diamond_send' => 0, 'sender_level' => 0], 1, 100],
            'at the top of the ladder' => [['total_diamond_send' => 950, 'sender_level' => 3], 3, 0],
        ];
    }

    /**
     * The gift sheet's bar says "you still need {exp} experience to reach level {next_sender_level}": the level is the step the remaining exp counts
     * to. It answered 0 for everybody ("to level 0") because it read an attribute of User that this feature took out of the model.
     *
     * @dataProvider theBarOfAUser
     */
    public function test_the_gift_sheet_bar_names_the_level_the_remaining_exp_counts_to(array $columns, int $nextLevel, int $remaining): void
    {
        Sanctum::actingAs(User::factory()->create($columns));

        $data = $this->getJson('api/users/level')->assertOk()->json('data');

        $this->assertSame($nextLevel, $data['next_sender_level']);
        $this->assertEquals($remaining, $data['remaining_to_next_level']);
    }

    public function test_the_user_badges_are_one_list_whatever_type_the_request_carries(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $asked = $this->getJson('api/levels/badges?type=2')->assertOk()->json('data');

        $this->assertNotEmpty($asked['sender'], 'the list holds the ladders of the table');
        $this->assertSame($asked, $this->getJson('api/levels/badges')->assertOk()->json('data'), 'no type: the same list, not a validation error');
        $this->assertSame($asked, $this->getJson('api/levels/badges?type=9')->assertOk()->json('data'), 'a type outside 1 to 5: the same list');
    }

    public function test_the_levels_screen_answers_the_gift_level_card(): void
    {
        Sanctum::actingAs(User::factory()->create(['total_diamond_send' => 350, 'total_diamond_received' => 120]));

        $data = $this->getJson('api/user-levels')->assertOk()->json('data');

        $this->assertArrayHasKey('gift_level', $data);
        $this->assertSame(2, (int) $data['gift_level']['sender_level']);
    }

    public function test_an_old_user_whose_stored_level_is_behind_the_ladder_is_corrected_when_he_opens_the_screen(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 950, 'sender_level' => 0]);
        Sanctum::actingAs($user);

        $this->getJson('api/users/level')->assertOk();

        $this->assertSame(3, (int) DB::table('users')->where('id', $user->id)->value('sender_level'));
    }
}
