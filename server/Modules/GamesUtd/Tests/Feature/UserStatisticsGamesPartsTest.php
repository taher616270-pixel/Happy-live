<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Admin\Support\UserStatisticParts;
use App\Helpers\UserCommon;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\AllGame;
use Tests\TestCase;

/**
 * The coin games' numbers reach the user statistics through the places the base leaves (rows of the totals and two
 * cards).
 */
final class UserStatisticsGamesPartsTest extends TestCase
{
    use DatabaseTransactions;

    /** Only the games' own parts are measured here; the rows and cards of another feature are that feature's to test. */
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([UserStatisticParts::ROW, UserStatisticParts::CARD] as $place) {
            foreach (array_keys(PanelSlots::all($place)) as $key) {
                if (PanelSlots::ownerOf($place, $key) !== 'games_utd') {
                    PanelSlots::forget($place, $key);
                }
            }
        }
    }

    private function userWithRounds(): User
    {
        $user = User::factory()->create();
        $game = AllGame::create(['name' => 'g-' . uniqid(), 'name_en' => 'g', 'custom_id' => 'c' . uniqid(), 'type' => AllGame::TYPE_UTD_GAMES, 'is_enable' => 1]);
        foreach ([[1, 300], [1, 200], [0, 120]] as [$type, $coins]) {
            DB::table('coin_game_users')->insert(['user_id' => $user->id, 'game_id' => $game->id, 'type' => $type, 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $user->fresh();
    }

    public function test_the_won_and_lost_coins_are_rows_of_the_statistics_and_count_in_the_totals(): void
    {
        $user = $this->userWithRounds();

        $stats = (new UserCommon())->userMoreStatistics($user);

        $this->assertEquals(500, $stats['earned']['coin_games']);
        $this->assertEquals(120, $stats['losed']['coin_games']);
        $this->assertEquals(array_sum($stats['earned']), $stats['total']['earned'], 'the won coins are part of the earned total');
        $this->assertEquals(array_sum($stats['losed']), $stats['total']['losed']);
    }

    public function test_the_two_cards_carry_the_winnings_losses_and_rounds(): void
    {
        $cards = collect(UserStatisticParts::cards($this->userWithRounds()))->keyBy('label');

        $this->assertEquals(500, $cards[trans('Game Winnings')]['value']);
        $this->assertSame('3 ' . trans('rounds'), $cards[trans('Game Winnings')]['sub']);
        $this->assertEquals(120, $cards[trans('Game Losses')]['value']);
    }

    public function test_without_the_games_the_statistics_have_no_game_numbers_and_the_base_names_no_port(): void
    {
        $was = PanelSlots::all(UserStatisticParts::ROW);
        PanelSlots::flush();
        try {
            $stats = (new UserCommon())->userMoreStatistics(User::factory()->create());
            $this->assertArrayNotHasKey('coin_games', $stats['earned']);
            $this->assertArrayNotHasKey('coin_games', $stats['losed']);
            $this->assertSame([], UserStatisticParts::cards(User::factory()->create()));
        } finally {
            $this->assertNotSame([], $was, 'the games registered their rows');
        }
        foreach (['app/Helpers/UserCommon.php', 'app/Admin/Controllers/UserStatisticsController.php'] as $file) {
            $this->assertStringNotContainsString('UserGameStats', (string) file_get_contents(base_path($file)), $file);
        }
        $this->assertFileDoesNotExist(app_path('Contracts/UserGameStats.php'));
    }
}
