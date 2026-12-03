<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Events\Services\ReportService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Taking a prize back - the unlocked read followed by an absolute write.
 *
 * Formerly part of ReturnChargeGuardTest, which also covered the
 * ReturnChargeAction chargeback flow. That flow is retired
 * (meow-live-backend#345, owner decision: no chargeback feature at
 * all) and its tests were removed with it; this file keeps the prize
 * retraction coverage, which is a separate, still-live feature
 * (ReportService::returnReward).
 *
 * It read the balance off an already loaded relation, subtracted in PHP and
 * save()d the total back. An absolute write does not take 5,000 coins, it
 * declares what the balance now is, based on a number read before the request
 * began and under no lock - so whatever committed in between is erased. The
 * concurrency below is real: the competing write runs on a second, separate
 * PDO handle and commits mid-request, exactly as another PHP-FPM worker
 * would.
 */
class PrizeRetractionGuardTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['rewards']);

        // Milestones and notifications hang off these models. None of them
        // touch a balance; letting them run would only add network.
        Queue::fake();

        Cache::flush();

        // A genuinely separate PDO handle - same server, same database, its own
        // session and its own transaction. Identical to ExchangeRaceTest.
        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    private function person(int $coins = 0): User
    {
        return User::factory()->create([
            'type_user' => 0,
            'agency_id' => 0,
            'is_host'   => 0,
            'coin_balance'        => $coins,
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /** A spend committing on another connection, gated the way the gift path gates it. */
    private function concurrentDebit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')
                ->where('id', $userId)
                ->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    private function prize(User $winner, int $coins): int
    {
        $rewardId = DB::table('rewards')->insertGetId([
            'type'       => 'coins',
            'level'      => 1,
            'target'     => (string) $coins,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $winnerRowId = DB::table('winners')->insertGetId([
            'weekly_star_id' => 1,
            'user_id'        => $winner->id,
            'level'          => 1,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        return DB::table('winner_rewards')->insertGetId([
            'winner_id'  => $winnerRowId,
            'reward_id'  => $rewardId,
            'type'       => 'weekly_star',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function takeBack(int $winnerRewardId)
    {
        return app(ReportService::class)->returnReward(new Request([
            'type'      => 'weekly',
            'reward_id' => $winnerRewardId,
        ]));
    }

    public function test_an_uncontended_prize_retraction_still_takes_the_coins_back(): void
    {
        $winner = $this->person(10000);
        $id     = $this->prize($winner, 5000);

        $this->assertTrue($this->takeBack($id));

        $this->assertSame(5000, $this->balance($winner->id));
        $this->assertSame(0, DB::table('winner_rewards')->where('id', $id)->count());
    }

    public function test_taking_a_prize_back_does_not_erase_a_gift_sent_at_the_same_moment(): void
    {
        $winner = $this->person(10000);
        $id     = $this->prize($winner, 5000);

        // The winner spends 2,000 in the window between the service reading the
        // balance and writing it back. Hooking the read is the only way to place
        // it there deterministically; the write itself is a real second
        // connection, committed before the service writes.
        $fired = false;
        User::retrieved(function (User $model) use (&$fired, $winner) {
            if ($fired || (int) $model->id !== (int) $winner->id) {
                return;
            }

            $fired = true;
            $this->concurrentDebit($winner->id, 2000);
        });

        $this->takeBack($id);

        $this->assertTrue($fired, 'the race never happened, so this test proved nothing');
        $this->assertSame(
            3000,
            $this->balance($winner->id),
            '10000 - 2000 spent - 5000 reclaimed = 3000; anything higher is a refunded spend'
        );
    }

    public function test_a_prize_larger_than_the_balance_is_not_half_reclaimed(): void
    {
        $winner = $this->person(1000);
        $id     = $this->prize($winner, 5000);

        $this->assertFalse($this->takeBack($id));

        $this->assertSame(1000, $this->balance($winner->id), 'no negative balance');
        $this->assertSame(
            1,
            DB::table('winner_rewards')->where('id', $id)->count(),
            'the award row stays, so the retraction can be retried once the coins are there'
        );
    }
}
