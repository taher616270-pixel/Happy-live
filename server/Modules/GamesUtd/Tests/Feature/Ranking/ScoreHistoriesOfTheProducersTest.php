<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Feature\Ranking;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\GamesScoreHistory;
use Modules\Gifts\Services\GiftsScoreHistory;
use Modules\LuckyGifts\Services\LuckyScoreHistory;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * What the producers of ranking points tell the ranking about the past (the ScoreHistory port): the gifts' giftPrice,
 * the lucky box's turnover and the coins the games paid out. Each answers as its live RankingFeed call does, over a
 * window whose ends the ranking decides.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Ranking')]
#[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
#[\PHPUnit\Framework\Attributes\Group('needs:LuckyGifts')]
final class ScoreHistoriesOfTheProducersTest extends RegressionTestCase
{
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Ranking', 'Gifts', 'LuckyGifts');

        // Other suites commit real rows: these assertions are about whole windows.
        foreach (['gift_logs', 'f_lucky__rounds', 'coin_game_users', 'coin_game_users_daily_aggregated'] as $t) {
            DB::table($t)->delete();
        }
    }

    private function gift(int $sender, int $receiver, float $price, string $at, int $giftId = 1, ?int $agency = null, ?int $roomOwner = null): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => $giftId, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $price,
            'sender_id' => $sender, 'receiver_id' => $receiver, 'roomowner_id' => $roomOwner ?? $receiver, 'agency_id' => $agency,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function normalGiftId(): int
    {
        return (int) DB::table("gifts")->insertGetId([
            "name" => "QA-NORMAL", "e_name" => "QA-NORMAL", "img" => "1.png", "type" => 1, "price" => 1,
            "created_at" => now(), "updated_at" => now(),
        ]);
    }

    private function luckyGiftId(): int
    {
        return (int) DB::table('gifts')->insertGetId([
            'name' => 'QA-LUCKY', 'e_name' => 'QA-LUCKY', 'img' => '1.png', 'type' => 6, 'price' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function turnover(int $user, int $giftId, float $bet, string $at): void
    {
        DB::table('f_lucky__rounds')->insert([
            'user_id' => $user, 'request_nonce' => uniqid('score-', true), 'odds_version_id' => 1, 'gift_id' => $giftId, 'hits' => 1, 'unit_bet' => (int) $bet,
            'bet_total' => (int) $bet, 'win_total' => 0, 'pool_before' => 0, 'pool_after' => 0, 'seed_hash' => str_repeat('a', 32), 'outcomes' => chr(0), 'created_at' => $at,
        ]);
    }

    public function test_the_gifts_report_each_side_of_a_gift_and_leave_a_lucky_gifts_host_cut_out_of_wealth_only(): void
    {
        $sender = $this->makeUser(); $host = $this->makeUser(); $owner = $this->makeUser();
        $normal = $this->normalGiftId();
        $lucky = $this->luckyGiftId();
        $at = '2026-10-20 12:00:00';
        $this->gift($sender->id, $host->id, 100, $at, $normal, null, $owner->id);
        $this->gift($sender->id, $host->id, 40, $at, $lucky, null, $owner->id);

        $history = new GiftsScoreHistory();
        $from = Carbon::parse('2026-10-20 00:00:00');
        $to = Carbon::parse('2026-10-20 23:59:59');

        $this->assertEqualsCanonicalizing(['wealth', 'charm', 'room', 'agency'], $history->sections());
        $this->assertEquals([$sender->id => 100.0], $history->scores('wealth', $from, $to), 'the lucky gift giftPrice is the host cut, not the sender spend');
        $this->assertEquals([$host->id => 140.0], $history->scores('charm', $from, $to));
        $this->assertEquals([$owner->id => 140.0], $history->scores('room', $from, $to));
        $this->assertSame([], $history->scores('lucky', $from, $to), 'a section it does not serve');
    }

    public function test_the_gifts_agency_board_counts_agency_rows_only(): void
    {
        $sender = $this->makeUser(); $host = $this->makeUser();
        $this->gift($sender->id, $host->id, 70, '2026-10-20 12:00:00', 1, null);
        $this->gift($sender->id, $host->id, 30, '2026-10-20 12:00:00', 1, 0);

        $this->assertSame([], (new GiftsScoreHistory())->scores('agency', Carbon::parse('2026-10-20 00:00:00'), null), 'no agency, or agency 0: nobody to score');
    }

    public function test_the_window_ends_are_inclusive_from_exclusive_when_asked_and_open_to_the_right(): void
    {
        $sender = $this->makeUser(); $host = $this->makeUser();
        $this->gift($sender->id, $host->id, 1, '2026-10-20 10:00:00');
        $this->gift($sender->id, $host->id, 10, '2026-10-20 11:00:00');
        $this->gift($sender->id, $host->id, 100, '2026-10-20 12:00:00');

        $h = new GiftsScoreHistory();
        $a = Carbon::parse('2026-10-20 10:00:00');
        $b = Carbon::parse('2026-10-20 12:00:00');

        $this->assertEquals([$host->id => 111.0], $h->scores('charm', $a, $b), 'both ends inclusive');
        $this->assertEquals([$host->id => 110.0], $h->scores('charm', $a, $b, true), 'from exclusive');
        $this->assertEquals([$host->id => 110.0], $h->scores('charm', $a, null, true), 'a tail: everything after, no upper bound');
        $this->assertEquals([$host->id => 11.0], $h->scores('charm', $a, Carbon::parse('2026-10-20 11:00:00')), 'to inclusive');
    }

    public function test_the_lucky_box_reports_the_turnover_for_the_lucky_and_the_wealth_sections(): void
    {
        $u1 = $this->makeUser(); $u2 = $this->makeUser();
        $gift = $this->luckyGiftId();
        $this->turnover($u1->id, $gift, 1000, '2026-10-20 12:00:00');
        $this->turnover($u1->id, $gift, 500, '2026-10-20 13:00:00');
        $this->turnover($u2->id, $gift, 7, '2026-10-19 12:00:00');

        $h = new LuckyScoreHistory();
        $from = Carbon::parse('2026-10-20 00:00:00');

        $this->assertSame(['wealth', 'lucky'], $h->sections());
        $this->assertEquals([$u1->id => 1500.0], $h->scores('lucky', $from, null));
        $this->assertEquals([$u1->id => 1500.0], $h->scores('wealth', $from, null));
        $this->assertEquals([$u1->id => 500.0], $h->scores('lucky', Carbon::parse('2026-10-20 12:00:00'), null, true));
    }

    public function test_the_games_report_the_coins_won_and_never_count_a_day_twice(): void
    {
        $u = $this->makeUser(); $other = $this->makeUser();
        $today = Carbon::now()->startOfDay();
        $yesterday = $today->copy()->subDay();
        $twoDaysAgo = $today->copy()->subDays(2);

        // Two days ago: only the aggregate has it; yesterday: the aggregate AND the raw rows; today: raw only.
        DB::table('coin_game_users_daily_aggregated')->insert([
            ['user_id' => $u->id, 'game_id' => 1, 'date' => $twoDaysAgo->toDateString(), 'total_win' => 300, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $u->id, 'game_id' => 1, 'date' => $yesterday->toDateString(), 'total_win' => 700, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $other->id, 'game_id' => 2, 'date' => $yesterday->toDateString(), 'total_win' => 50, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $raw = fn (int $user, int $coins, int $type, Carbon $at) => DB::table('coin_game_users')->insert([
            'user_id' => $user, 'coins' => $coins, 'type' => $type, 'game_id' => '1', 'created_at' => $at, 'updated_at' => $at,
        ]);
        $raw($u->id, 700, 1, $yesterday->copy()->setTime(12, 0));
        $raw($u->id, 20, 1, $today->copy()->setTime(0, 0, 1));
        $raw($u->id, 999, 0, $today->copy()->setTime(0, 0, 2));   // a loss is not a win
        $raw($other->id, 5, 1, $today->copy()->setTime(0, 0, 3));

        $h = new GamesScoreHistory();
        $now = $today->copy()->setTime(0, 0, 30);

        $this->assertSame(['games'], $h->sections());
        $this->assertEquals(
            [$u->id => 300.0 + 700.0 + 20.0, $other->id => 50.0 + 5.0],
            $h->scores('games', $twoDaysAgo, $now),
            'a window that opens at midnight takes its past days from the aggregate and only the tail from the raw rows'
        );
        $this->assertEquals(
            [$u->id => 700.0 + 20.0, $other->id => 5.0],
            $h->scores('games', $yesterday->copy()->setTime(0, 0, 1), $now),
            'a window that does not open at midnight is summed from the raw rows'
        );
        $this->assertEquals([$other->id => 5.0], $h->scores('games', $today->copy()->setTime(0, 0, 2), $now, true), 'from exclusive');
    }
}
