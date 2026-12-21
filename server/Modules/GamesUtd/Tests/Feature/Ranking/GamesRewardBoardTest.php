<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Ranking;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RankingReward\Console\DailyRankingRewardCommand;
use Modules\RankingReward\Entities\RankingType;
use Modules\RankingReward\Support\RewardBoards;
use Tests\TestCase;

/** The Game board of the ranking prizes pays the coins each player won in the period asked. */
#[\PHPUnit\Framework\Attributes\Group('needs:RankingReward')]
final class GamesRewardBoardTest extends TestCase
{
    use DatabaseTransactions;

    private function win(int $userId, int $coins, string $at, int $type = 1): void
    {
        DB::table('coin_game_users')->insert(['user_id' => $userId, 'coins' => $coins, 'type' => $type, 'created_at' => $at, 'updated_at' => $at]);
    }

    public function test_the_provider_registers_the_game_tab_and_its_name(): void
    {
        $this->assertContains('game', RewardBoards::types());
        $this->assertArrayHasKey('game', RewardBoards::names());
        $this->assertNotNull(RewardBoards::board('game'));
    }

    public function test_the_board_is_the_coins_won_yesterday_best_first_and_skips_losses_and_other_days(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $c = User::factory()->create();
        $y = Carbon::yesterday()->setTime(12, 0)->toDateTimeString();
        $this->win($a->id, 50, $y);
        $this->win($b->id, 80, $y);
        $this->win($b->id, 30, $y);
        $this->win($c->id, 999, $y, 0);
        $this->win($c->id, 999, Carbon::today()->setTime(1, 0)->toDateTimeString());

        $rows = (new DailyRankingRewardCommand())->getRankingList(new RankingType(['type' => 'game']))
            ->filter(fn ($r) => in_array($r->user_id, [$a->id, $b->id, $c->id], true))->values();

        $this->assertSame([$b->id, $a->id], $rows->pluck('user_id')->all());
        $this->assertSame([110.0, 50.0], $rows->pluck('exp')->all());
    }

    public function test_the_board_takes_the_period_the_payout_asks(): void
    {
        $a = User::factory()->create();
        $this->win($a->id, 70, '2026-03-10 10:00:00');

        $rows = (RewardBoards::board('game'))(Carbon::parse('2026-03-09')->startOfWeek(), Carbon::parse('2026-03-15')->endOfWeek());

        $this->assertSame(70.0, (float) $rows->firstWhere('user_id', $a->id)->exp);
    }
}
