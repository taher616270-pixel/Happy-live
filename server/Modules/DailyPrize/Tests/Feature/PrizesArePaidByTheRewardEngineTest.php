<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Models\User;
use App\Rewards\RewardSurfaces;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Contracts\GrantsPrize;
use Modules\DailyPrize\Services\PrizeKindClosed;
use Modules\DailyPrize\Support\PrizeTypes;
use Tests\TestCase;

/**
 * The daily prize (and the tasks add-on, which pays through the same GrantsPrize port) gives its prizes through the reward engine
 * (Rewards::give): each prize is a row of `reward_grants` on the `daily_prize` surface, and its coins are the same DAILY_GIFT ledger line and
 * the same balance as before. The numbers do not change; only the way of paying does.
 */
final class PrizesArePaidByTheRewardEngineTest extends TestCase
{
    use DatabaseTransactions;

    private function user(int $coins = 1000): User
    {
        return User::findOrFail(DB::table('users')->insertGetId([
            'name' => 'pe-' . uniqid(), 'uid' => 'PE' . random_int(100000, 999999), 'coin_balance' => $coins, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_a_coin_prize_is_a_reward_row_of_the_surface_and_the_same_ledger_line_and_balance(): void
    {
        $user = $this->user();

        app(GrantsPrize::class)->grant('coins', $user, '250', 0);

        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $log = DB::table('user_coin_logs')->where('user_id', $user->id)->first();
        $this->assertSame('daily_gift', (string) $log->type);
        $this->assertEquals(250, $log->amount);
        $grant = DB::table('reward_grants')->where('user_id', $user->id)->first();
        $this->assertNotNull($grant, 'the prize is recorded by the engine');
        $this->assertSame([PrizeTypes::SURFACE, 'coins', '250', 'daily-gifts'], [$grant->surface, $grant->kind, $grant->target, $grant->origin]);
        $this->assertSame(1, DB::table('reward_grants')->where('user_id', $user->id)->count());
    }

    public function test_a_prize_of_no_amount_pays_nothing_and_records_nothing(): void
    {
        $user = $this->user();

        foreach (['0', '-5', 'abc', ''] as $amount) {
            app(GrantsPrize::class)->grant('coins', $user, $amount, 0);
        }
        app(GrantsPrize::class)->grant('', $user, '5', 0);

        $this->assertEquals(1000, DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('reward_grants')->where('user_id', $user->id)->count());
    }

    public function test_the_surface_is_declared_by_the_feature_with_the_coin_reason_of_its_ledger_line(): void
    {
        $surfaces = app(RewardSurfaces::class);

        $this->assertSame('daily_prize', $surfaces->owner(PrizeTypes::SURFACE));
        $this->assertSame('daily-gift', $surfaces->coinReason(PrizeTypes::SURFACE));
    }

    public function test_a_kind_nobody_serves_refuses_the_claim_and_leaves_no_row(): void
    {
        $user = $this->user();

        try {
            app(GrantsPrize::class)->grant('no_such_kind', $user, '1', 0);
            $this->fail('a prize nobody can pay must be refused');
        } catch (PrizeKindClosed) {
            $this->assertSame(0, DB::table('reward_grants')->where('user_id', $user->id)->count());
        }
    }
}
