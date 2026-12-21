<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * games.bet_total and games.bettors_over: the coins BET (type 0, never the wins) in a window, read from today's table
 * and the archive together. The day is one of UTC+3, so its first hours are archived and the rest is still in
 * coin_game_users. Rows sit on both edges of the window.
 */
final class GamesBetTotalCallsTest extends TestCase
{
    use DatabaseTransactions;

    private Carbon $from;
    private Carbon $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->from = Carbon::parse('2026-11-23 00:00:00', 'Asia/Riyadh');
        $this->to = $this->from->copy()->addDay();
    }

    private function current(int $userId, int $coins, int $type, string $atUtc): void
    {
        $at = Carbon::parse($atUtc, 'UTC')->setTimezone((string) config('app.timezone'));
        DB::table('coin_game_users')->insert(['user_id' => $userId, 'game_id' => 1, 'coins' => $coins, 'type' => $type, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function archived(int $userId, int $coins, int $type, string $atUtc): void
    {
        $at = Carbon::parse($atUtc, 'UTC')->setTimezone((string) config('app.timezone'));
        DB::table('coin_game_users_archive')->insert([
            'id' => (int) DB::table('coin_game_users_archive')->max('id') + 1 + (int) DB::table('coin_game_users')->max('id'),
            'user_id' => $userId, 'game_id' => 1, 'coins' => $coins, 'type' => (string) $type,
            'created_ym' => (int) $at->format('Ymd'), 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function user(): int
    {
        return (int) User::factory()->create()->id;
    }

    public function test_a_users_bets_are_summed_over_the_archive_and_today_with_both_edges_and_no_wins(): void
    {
        $me = $this->user();
        $other = $this->user();
        $this->archived($me, 7000, 0, '2026-11-22 20:59:59');   // the second before the day: out
        $this->archived($me, 100, 0, '2026-11-22 21:00:00');    // the first second of the day, already archived: in
        $this->archived($me, 999, 1, '2026-11-22 22:30:00');    // a win: never counts
        $this->current($me, 200, 0, '2026-11-23 10:00:00');     // today, not archived yet: in
        $this->current($me, 300, 0, '2026-11-23 20:59:59');     // the last second of the day: in
        $this->current($me, 888, 1, '2026-11-23 11:00:00');     // a win
        $this->current($me, 5000, 0, '2026-11-23 21:00:00');    // the next day: out
        $this->current($other, 4000, 0, '2026-11-23 12:00:00'); // somebody else

        $this->assertSame(600, FeatureCalls::call('games.bet_total', -1, $me, $this->from, $this->to));
        $this->assertSame(600, FeatureCalls::call('games.bet_total', -1, $me, $this->from->copy()->utc(), $this->to->copy()->utc()), 'the zone of the bounds does not change the window');
        $this->assertSame(0, FeatureCalls::call('games.bet_total', -1, $this->user(), $this->from, $this->to), 'no bets is 0');
    }

    public function test_the_bettors_over_a_threshold_come_by_id_with_their_totals_page_by_page(): void
    {
        $split = $this->user();     // 150 archived + 450 today = 600
        $exact = $this->user();     // 250 today: exactly the threshold
        $archivedOnly = $this->user(); // 1000, all archived
        $winner = $this->user();    // 100 bet, 900 won: under
        $outside = $this->user();   // 900 bet the day before: under
        $this->archived($split, 150, 0, '2026-11-22 23:00:00');
        $this->current($split, 450, 0, '2026-11-23 08:00:00');
        $this->current($exact, 250, 0, '2026-11-23 09:00:00');
        $this->archived($archivedOnly, 1000, 0, '2026-11-22 21:00:00');
        $this->current($winner, 100, 0, '2026-11-23 09:00:00');
        $this->current($winner, 900, 1, '2026-11-23 09:01:00');
        $this->archived($outside, 900, 0, '2026-11-22 20:59:59');

        $all = FeatureCalls::call('games.bettors_over', ['x'], $this->from, $this->to, 250, 0, 500);
        $this->assertSame([$split => 600, $exact => 250, $archivedOnly => 1000], $all);
        $ids = array_keys($all);
        $sorted = $ids;
        sort($sorted);
        $this->assertSame($sorted, $ids, 'in id order');

        $first = FeatureCalls::call('games.bettors_over', ['x'], $this->from, $this->to, 250, 0, 2);
        $this->assertSame([$split => 600, $exact => 250], $first);
        $next = FeatureCalls::call('games.bettors_over', ['x'], $this->from, $this->to, 250, array_key_last($first), 2);
        $this->assertSame([$archivedOnly => 1000], $next, 'the next page starts after the last id');
        $this->assertSame([], FeatureCalls::call('games.bettors_over', ['x'], $this->from, $this->to, 250, $archivedOnly, 2));
    }
}
