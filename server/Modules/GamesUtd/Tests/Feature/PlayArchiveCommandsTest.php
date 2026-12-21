<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Tests\Support\PlaysGames;
use Tests\TestCase;

/** The nightly commands of the play tables: a day that was not done ends in a failure that is logged and names itself. */
final class PlayArchiveCommandsTest extends TestCase
{
    use DatabaseTransactions;
    use PlaysGames;

    public function test_the_aggregate_sums_a_day_of_both_tables_and_again_gives_the_same(): void
    {
        $user = User::factory()->create();
        $game = $this->game();
        $day = now()->subDays(2);
        $this->round($user->id, $game, self::LOST, 40, $day);
        $this->archivedRound($user->id, $game, self::WON, 9, $day);

        foreach ([1, 2] as $time) {
            $this->artisan('coin-game:aggregate', ['--date' => $day->toDateString()])->assertExitCode(0);
            $this->assertSame([[40, 9, 31]], DB::table('coin_game_users_daily_aggregated')->where('user_id', $user->id)->get()
                ->map(fn ($row) => [(int) $row->total_loss, (int) $row->total_win, (int) $row->app_profit])->all(), "run {$time}");
        }
    }

    public function test_an_aggregate_that_fails_says_so(): void
    {
        Log::spy();
        $this->refuseStatementsWith('INSERT INTO coin_game_users_daily_aggregated');

        $this->artisan('coin-game:aggregate', ['--date' => '2026-03-04'])
            ->expectsOutputToContain('php artisan coin-game:aggregate --date=2026-03-04')
            ->assertExitCode(1);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => $message === 'coin-game:aggregate failed' && $context['date'] === '2026-03-04')->once();
    }

    public function test_an_archive_that_fails_says_so(): void
    {
        Log::spy();
        $this->refuseStatementsWith('ALTER TABLE coin_game_users_archive');

        $this->artisan('coin_game:archive', ['date' => '2026-03-04'])
            ->expectsOutputToContain('php artisan coin_game:archive 2026-03-04')
            ->assertExitCode(1);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => $message === 'coin_game:archive failed' && $context['date'] === '2026-03-04')->once();
    }

    public function test_the_monthly_backfill_leaves_today_out(): void
    {
        $user = User::factory()->create();
        $game = $this->game();
        $this->round($user->id, $game, self::LOST, 40, now()->subDay());
        $this->round($user->id, $game, self::LOST, 5, now());

        $this->artisan('aggregate:old-coin-game-users', ['--start' => now()->subDay()->toDateString(), '--end' => now()->toDateString()])->assertExitCode(0);

        $this->assertSame([now()->subDay()->toDateString()], DB::table('coin_game_users_daily_aggregated')->where('user_id', $user->id)->pluck('date')->all());
    }
}
