<?php

namespace Modules\Events\Tests\Feature\EventWeeklyCp;

use App\Services\Rewards\RewardGrant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\CP\Ports\CoupleGiftTotals;
use Modules\CP\Ports\CoupleTotal;
use Modules\Events\Entities\WeeklyStar;
use Modules\Events\Tests\Support\FakeCoupleGiftTotals;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The weekly CP winners are paid once and only recorded as paid when the prize really reached them (Mariam, round 2, P2 x2 + P3):
 * a prize the granter refused is not written to cp_winner_rewards (and is logged critical), a winner is claimed by a unique row so a
 * second / racing run pays nothing, the coins carry a ledger key, and a winner whose user is gone never breaks the command.
 */
final class WeeklyCpWinnerPaymentTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    private function user(string $name): int
    {
        return $this->fillRow('users', ['name' => $name, 'uid' => 'WP' . random_int(100000, 999999), 'coin_balance' => 0, 'new_gift' => 0]);
    }

    private function bindPort(array $answer): void
    {
        $this->app->instance(CoupleGiftTotals::class, new class($answer) extends FakeCoupleGiftTotals {
            public function __construct(private array $answer)
            {
            }

            public function topCouples(\DateTimeInterface $from, \DateTimeInterface $to, array $giftIds, int $limit): array
            {
                return $this->answer;
            }

            public function rankOf(int $cpId, \DateTimeInterface $from, \DateTimeInterface $to, array $giftIds): ?int
            {
                return null;
            }
        });
    }

    private function eventWithPrize(string $type, string $target): array
    {
        $event = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->subDays(7)->toDateString(), 'end_date' => now()->toDateString()]);
        $event->gifts()->sync([$this->fillRow('gifts')]);
        $prize = $this->fillRow('weekly_cp_gifts', ['weekly_cp_id' => $event->id, 'level' => 1, 'type' => $type, 'target' => $target, 'gender' => 'all', 'expire' => '7']);

        return [$event, $prize];
    }

    private function coins(int $userId): float
    {
        return (float) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    public function test_a_coin_prize_is_paid_to_both_with_a_ledger_key_and_recorded(): void
    {
        [$event, $prize] = $this->eventWithPrize('coins', '50');
        [$a, $b] = [$this->user('A'), $this->user('B')];
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $winner = DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->first();
        $key = "weekly-cp:{$winner->id}:{$prize}";
        $this->assertEquals(50, $this->coins($a));
        $this->assertEquals(50, $this->coins($b));
        // the wallet keys a payout by its reason and the payer's key (e1ab63fea8: "<reason id>:<reason>|<key>"), and the payer's key is per user
        foreach ([$a, $b] as $user) {
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user)->where('idempotency_key', 'like', "%|{$key}:{$user}")->count(), 'one keyed ledger line per user');
        }
        $this->assertSame(1, DB::table('cp_winner_rewards')->where('reward_id', $prize)->count());
    }

    public function test_a_second_run_for_the_same_couple_pays_nothing(): void
    {
        [$event, $prize] = $this->eventWithPrize('coins', '50');
        [$a, $b] = [$this->user('A'), $this->user('B')];
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);
        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertEquals(50, $this->coins($a), 'paid twice');
        $this->assertEquals(50, $this->coins($b));
        $this->assertSame(1, DB::table('cp_winner_rewards')->where('reward_id', $prize)->count());
    }

    public function test_the_database_refuses_the_same_couple_twice_for_one_event(): void
    {
        [$event] = $this->eventWithPrize('coins', '50');
        $row = ['weekly_cp_id' => $event->id, 'user_one_id' => 7, 'user_two_id' => 8, 'type_relation' => 'lovely', 'level' => 1, 'total_price' => 1];

        $this->assertSame(1, DB::table('weekly_cp_winners')->insertOrIgnore($row));
        $this->assertSame(0, DB::table('weekly_cp_winners')->insertOrIgnore($row), 'the racing run is the one that inserts nothing');

        $this->expectException(QueryException::class);
        DB::table('weekly_cp_winners')->insert($row);
    }

    public function test_a_winner_already_claimed_by_another_run_is_not_paid_by_this_one(): void
    {
        [$event, $prize] = $this->eventWithPrize('coins', '50');
        [$a, $b] = [$this->user('A'), $this->user('B')];
        // the other run's claim, committed before this run's insert, and already paid by it
        DB::table('weekly_cp_winners')->insert(['weekly_cp_id' => $event->id, 'user_one_id' => $a, 'user_two_id' => $b, 'type_relation' => 'lovely', 'level' => 1, 'total_price' => 500, 'payment_pending' => 0]);
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertEquals(0, $this->coins($a));
        $this->assertSame(0, DB::table('cp_winner_rewards')->count());
    }

    public function test_a_prize_the_granter_refused_is_logged_and_not_recorded_as_given(): void
    {
        [$event, $prize] = $this->eventWithPrize('ware', '5');
        [$a, $b] = [$this->user('A'), $this->user('B')];
        // no granter served = every reward type is closed (what a server without the inventory feature has)
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500)]);
        Log::spy();

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertSame(0, DB::table('cp_winner_rewards')->where('reward_id', $prize)->count(), 'a prize nobody received was recorded as given');
        Log::shouldHaveReceived('critical')->withArgs(fn ($message) => str_contains($message, 'weekly cp'))->atLeast()->once();
        $this->assertSame(1, DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->count(), 'the winner itself still stands');
    }

    public function test_a_winner_whose_user_is_gone_does_not_break_the_command_or_the_other_winners(): void
    {
        [$event, $prize] = $this->eventWithPrize('coins', '50');
        $this->fillRow('weekly_cp_gifts', ['weekly_cp_id' => $event->id, 'level' => 2, 'type' => 'coins', 'target' => '50', 'gender' => 'all', 'expire' => '7']);
        [$c, $d] = [$this->user('C'), $this->user('D')];
        $this->bindPort([
            new CoupleTotal(10, 99999991, 99999992, 'lovely', 500),
            new CoupleTotal(11, $c, $d, 'lovely', 300),
        ]);
        Log::spy();

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        Log::shouldHaveReceived('critical')->withArgs(fn ($message) => str_contains($message, 'does not exist'))->once();
        $this->assertSame(2, DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->count());
        $this->assertEquals(50, $this->coins($c), 'the second couple of the podium was still paid');
    }
}
