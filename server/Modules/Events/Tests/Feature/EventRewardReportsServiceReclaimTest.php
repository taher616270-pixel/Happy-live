<?php

namespace Modules\Events\Tests\Feature;

use Modules\Events\Ports\EventRewardReports;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The coin branch of EventRewardReportsService::reclaim, asked of the service itself (the Wallet guard tests still go
 * through ReportService until the base is switched to the port): coins leave the winner's balance, the ledger line carries
 * the right type, the prize row goes, and every refusal leaves the prize standing.
 */
class EventRewardReportsServiceReclaimTest extends TestCase
{
    use DatabaseTransactions;

    private function person(int $coins): User
    {
        return User::factory()->create(['type_user' => 0, 'is_host' => 0, 'coin_balance' => $coins] + (Schema::hasColumn('users', 'agency_id') ? ['agency_id' => 0] : []));
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function weeklyCoinPrize(?int $winnerUserId, int $coins): int
    {
        $rewardId = DB::table('rewards')->insertGetId([
            'type' => 'coins', 'level' => 1, 'target' => (string) $coins, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $winnerRowId = DB::table('winners')->insertGetId([
            'weekly_star_id' => 1, 'user_id' => $winnerUserId ?? 2147483000, 'level' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('winner_rewards')->insertGetId([
            'winner_id' => $winnerRowId, 'reward_id' => $rewardId, 'type' => 'weekly_star',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pkCoinPrize(User $winner, int $coins): int
    {
        $pkEventId = DB::table('pk_events')->insertGetId([
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $pkWinnerId = DB::table('pk_winners')->insertGetId([
            'pk_event_id' => $pkEventId, 'user_id' => $winner->id, 'level' => 1, 'pk_type' => 'winner',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $rewardId = DB::table('pk_rewards')->insertGetId([
            'pk_event_id' => $pkEventId, 'type' => 'coins', 'level' => 1, 'target' => (string) $coins,
            'pk_type' => 'winner', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('reward_winner_pks')->insertGetId([
            'pk_winner_id' => $pkWinnerId, 'pk_reward_id' => $rewardId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lastLog(int $userId): ?object
    {
        return DB::table('user_coin_logs')->where('user_id', $userId)->orderByDesc('id')->first();
    }

    public function test_a_weekly_coin_prize_is_taken_back_logged_as_weekly_star_and_the_row_removed(): void
    {
        $winner = $this->person(5000);
        $id = $this->weeklyCoinPrize($winner->id, 2000);

        $this->assertTrue(app(EventRewardReports::class)->reclaim('weekly', $id));

        $this->assertSame(3000, $this->balance($winner->id));
        $this->assertSame('weekly_star', $this->lastLog($winner->id)->type);
        $this->assertSame(0, DB::table('winner_rewards')->where('id', $id)->count());
    }

    public function test_a_pk_coin_prize_is_taken_back_logged_as_pk_and_the_row_removed(): void
    {
        if (! Module::isEnabled('EventPk')) {
            $this->markTestSkipped('The PK add-on (EventPk) is not installed: it owns the PK prize table and its take-back.');
        }

        $winner = $this->person(5000);
        $id = $this->pkCoinPrize($winner, 2000);

        $this->assertTrue(app(EventRewardReports::class)->reclaim('pk', $id));

        $this->assertSame(3000, $this->balance($winner->id));
        $this->assertSame('pk_event', $this->lastLog($winner->id)->type);
        $this->assertSame(0, DB::table('reward_winner_pks')->where('id', $id)->count());
    }

    public function test_a_prize_larger_than_the_balance_is_refused_and_left_standing(): void
    {
        $winner = $this->person(1000);
        $id = $this->weeklyCoinPrize($winner->id, 5000);

        $this->assertFalse(app(EventRewardReports::class)->reclaim('weekly', $id));

        $this->assertSame(1000, $this->balance($winner->id));
        $this->assertSame(1, DB::table('winner_rewards')->where('id', $id)->count(), 'the prize must stay so it can be retried');
    }

    public function test_a_prize_whose_winner_no_longer_resolves_is_refused_and_left_standing(): void
    {
        $id = $this->weeklyCoinPrize(null, 2000);

        $this->assertFalse(app(EventRewardReports::class)->reclaim('weekly', $id));

        $this->assertSame(1, DB::table('winner_rewards')->where('id', $id)->count());
    }

    public function test_the_prize_row_is_read_with_a_row_lock_inside_the_transaction(): void
    {
        $winner = $this->person(5000);
        $id = $this->weeklyCoinPrize($winner->id, 100);

        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = strtolower($query->sql);
        });
        app(EventRewardReports::class)->reclaim('weekly', $id);

        $locked = array_filter($statements, fn ($sql) => str_contains($sql, 'from `winner_rewards`') && str_contains($sql, 'for update'));
        $this->assertNotEmpty($locked, 'the claim on the prize row must be a SELECT ... FOR UPDATE');
    }
}
