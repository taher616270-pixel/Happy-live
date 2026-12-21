<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\CoinReportGames;
use Modules\GamesUtd\Services\EloquentUserGameStats;
use Modules\GamesUtd\Tests\Support\PlaysGames;
use Tests\TestCase;

/** The panel's game totals read every round once, in whichever of the three play tables it is. */
final class PlayTotalsTest extends TestCase
{
    use DatabaseTransactions;
    use PlaysGames;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('coin_game_users_daily_aggregated')->delete();
    }

    /** Lost 1 + 20 + 300 + 4000, won 5 + 60: one amount for each place a round may be in. */
    private function playerWithRoundsEverywhere(): User
    {
        $user = User::factory()->create();
        $game = $this->game();
        $this->archivedRound($user->id, $game, self::LOST, 1, now()->subDays(6)->setTime(9, 0));
        $this->archivedRound($user->id, $game, self::LOST, 20, now()->subDays(4)->setTime(9, 0));
        $this->archivedRound($user->id, $game, self::WON, 5, now()->subDays(4)->setTime(9, 0));
        $this->aggregatedDay($user->id, $game, 20, 5, now()->subDays(4));
        $this->archivedRound($user->id, $game, self::LOST, 300, now()->subDay()->setTime(0, 0));
        $this->round($user->id, $game, self::LOST, 4000, now());
        $this->round($user->id, $game, self::WON, 60, now());

        return $user->fresh();
    }

    public function test_a_user_s_coins_and_rounds_hold_the_archived_days(): void
    {
        $user = $this->playerWithRoundsEverywhere();
        $stats = app(EloquentUserGameStats::class);

        $this->assertSame(4321, $stats->coinsLost($user));
        $this->assertSame(65, $stats->coinsWon($user));
        $this->assertSame(6, $stats->rounds($user));
    }

    public function test_the_two_amounts_of_a_user_are_asked_once_in_a_request(): void
    {
        $user = $this->playerWithRoundsEverywhere();
        app(EloquentUserGameStats::class)->coinsLost($user);

        DB::enableQueryLog();
        app(EloquentUserGameStats::class)->coinsWon($user);
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_today_is_read_from_its_rounds_even_when_it_was_aggregated_early(): void
    {
        $user = User::factory()->create();
        $game = $this->game();
        $this->aggregatedDay($user->id, $game, 10, 0, now());
        $this->round($user->id, $game, self::LOST, 10, now());
        $this->round($user->id, $game, self::LOST, 7, now());

        $this->assertSame(17, app(EloquentUserGameStats::class)->coinsLost($user));
    }

    public function test_the_report_s_cards_and_rows_cover_the_same_days_and_player(): void
    {
        $user = $this->playerWithRoundsEverywhere();
        $this->playerWithRoundsEverywhere();

        foreach ([
            [[], [4321, 65]],
            [['from_date' => now()->subDays(4)->toDateString(), 'to_date' => now()->subDay()->toDateString()], [320, 5]],
            [['from_date' => now()->subDays(9)->toDateString(), 'to_date' => now()->subDays(5)->toDateString()], [1, 0]],
            [['from_date' => now()->toDateString()], [4000, 60]],
        ] as [$days, [$lost, $won]]) {
            request()->replace($days + ['user_id' => $user->id]);

            $this->assertSame(['total_lose' => $lost, 'total_win' => $won, 'difference' => $lost - $won], CoinReportGames::cards(), json_encode($days));

            $rows = CoinReportGames::grid()->model()->buildData(false);
            $this->assertSame([[$user->id, $lost, $won]], $rows->map(fn ($row) => [(int) $row->user_id, (int) $row->total_coins_lose, (int) $row->total_coins_win])->all(), json_encode($days));
        }
    }

    public function test_the_profit_card_of_the_games_page_holds_the_archived_days(): void
    {
        $game = $this->game();
        $user = User::factory()->create();
        $day = now()->subMonths(3)->startOfMonth();
        $query = '?from_date=' . $day->toDateString() . '&to_date=' . $day->toDateString();
        $admin = $this->employee(['browse-games']);
        $before = $this->profit($this->actingAs($admin, 'admin')->get('/admin/all-games' . $query)->assertOk()->getContent());

        $this->archivedRound($user->id, $game, self::LOST, 70_000_000, $day->copy()->setTime(5, 0));
        $this->archivedRound($user->id, $game, self::WON, 1_000_000, $day->copy()->setTime(6, 0));

        $this->assertSame($before + 69_000_000, $this->profit($this->actingAs($admin, 'admin')->get('/admin/all-games' . $query)->assertOk()->getContent()));
    }

    private function profit(string $html): int
    {
        $this->assertSame(1, preg_match('/' . preg_quote(e(__('Game profits')), '/') . '.*?(-?[\d,]+)\s*</s', strip_tags($html, '<div>'), $found), 'the page has no profit card');

        return (int) str_replace(',', '', $found[1]);
    }
}
