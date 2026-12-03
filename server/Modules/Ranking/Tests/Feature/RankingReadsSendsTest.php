<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Ports\RankingFeed;
use Modules\Ranking\Ports\ScoreHistories;
use Modules\Ranking\Repositories\RankingRepository;
use Modules\Ranking\Tests\Support\RequiresFeatures;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A lucky gift is a send and a receive like any other gift, and the ranking must say so: what the sender spent is on the wealth board AND
 * the lucky board, what the receiver was paid is on the charm board, and a person who sends to themselves is on all three. The boards
 * are rebuilt every 15 minutes from what the producers report (the ScoreHistory port), so the producers' history must name the engine
 * that is in use (f_lucky__rounds), not only the one it replaced; and the live side (FinishLuckyRound) must feed the same numbers.
 *
 * The page reads one batch of users for the rows shown, never one query per row.
 */
#[Group('needs:Gifts')]
#[Group('needs:LuckyGifts')]
final class RankingReadsSendsTest extends RegressionTestCase
{
    use RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Ranking', 'Gifts', 'LuckyGifts');
    }

    private function luckyGiftId(): int
    {
        return (int) DB::table('gifts')->insertGetId([
            'name' => 'QA-LUCKY', 'e_name' => 'QA-LUCKY', 'img' => '1.png', 'type' => 6, 'price' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function round(int $user, int $giftId, int $bet, int $hostCut, string $at): void
    {
        DB::table('f_lucky__odds_versions')->insertOrIgnore(['id' => 1, 'app_bps' => 0, 'host_bps' => 0, 'rtp_bps' => 0, 'denominator' => 1, 'weights' => '[]']);
        DB::table('f_lucky__rounds')->insert([
            'user_id' => $user, 'request_nonce' => 'qa-' . uniqid(), 'odds_version_id' => 1, 'gift_id' => $giftId, 'hits' => 1,
            'unit_bet' => $bet, 'bet_total' => $bet, 'host_cut' => $hostCut, 'pool_before' => 0, 'pool_after' => 0,
            'seed_hash' => str_repeat('a', 32), 'outcomes' => 'a', 'created_at' => $at,
        ]);
    }

    private function supporterRow(int $sender, int $receiver, float $price, int $giftId, string $at): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => $giftId, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $price,
            'sender_id' => $sender, 'receiver_id' => $receiver, 'agency_id' => null,
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function test_a_lucky_send_to_yourself_is_on_the_wealth_the_charm_and_the_lucky_boards(): void
    {
        $me = $this->makeUser();
        $gift = $this->luckyGiftId();
        $at = '2026-11-14 08:58:00';
        $this->round((int) $me->id, $gift, 440, 44, $at);
        $this->supporterRow((int) $me->id, (int) $me->id, 44, $gift, $at);

        $repo = app(RankingRepository::class);
        $from = Carbon::parse('2026-11-14 00:00:00');
        $to = Carbon::parse('2026-11-14 23:59:59');

        $this->assertSame(440.0, (float) ($repo->sectionScores('lucky', $from, $to)[$me->id] ?? 0), 'the lucky board: what was sent');
        $this->assertSame(440.0, (float) ($repo->sectionScores('wealth', $from, $to)[$me->id] ?? 0), 'wealth: the sender\'s value, the host cut stays out of it');
        $this->assertSame(44.0, (float) ($repo->sectionScores('charm', $from, $to)[$me->id] ?? 0), 'charm: what the receiver was paid');
    }

    public function test_the_live_side_of_a_finished_round_feeds_lucky_wealth_and_the_receivers_charm(): void
    {
        $recorder = new class implements RankingFeed {
            public array $added = [];
            public function add(string $section, int|string $member, int|float|string $points): void { $this->added[] = [$section, (int) $member, (float) $points]; }
            public function addBatch(array $bySection): void { foreach ($bySection as $s => $m) { foreach ($m as $id => $p) { $this->added[] = [$s, (int) $id, (float) $p]; } } }
            public function gamePlayed(int $userId, int $coins): void {}
        };
        $this->app->instance(RankingFeed::class, $recorder);
        \Illuminate\Support\Facades\Queue::fake();

        $me = $this->makeUser();
        (new \Modules\LuckyGifts\Jobs\FinishLuckyRound([
            'round_id' => random_int(900000, 990000), 'user_id' => (int) $me->id, 'total_diamond' => 440, 'place_session' => 44,
            'receivers_ids' => [(int) $me->id], 'place' => null, 'place_id' => 0,
        ]))->handle();

        $this->assertContains(['lucky', (int) $me->id, 440.0], $recorder->added);
        $this->assertContains(['wealth', (int) $me->id, 440.0], $recorder->added);
        $this->assertContains(['charm', (int) $me->id, 44.0], $recorder->added, 'a send to yourself is paid to you: it counts on both sides');
    }

    public function test_the_page_reads_its_users_in_one_batch_whatever_the_number_of_rows(): void
    {
        $repo = app(RankingRepository::class);
        $few = array_map(fn () => ['member' => (string) $this->makeUser()->id, 'score' => 5.0], range(1, 2));
        $many = array_map(fn () => ['member' => (string) $this->makeUser()->id, 'score' => 5.0], range(1, 10));

        $repo->hydrateRanking([['member' => (string) $this->makeUser()->id, 'score' => 1.0]], 'sender', 2); // the first call pays the schema lookups once

        DB::enableQueryLog();
        DB::flushQueryLog();
        $repo->hydrateRanking($few, 'sender', 2);
        $forFew = count(DB::getQueryLog());
        DB::flushQueryLog();
        $repo->hydrateRanking($many, 'sender', 2);
        $forMany = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertGreaterThan(0, $forFew);
        $this->assertSame($forFew, $forMany, '10 rows cost the same queries as 2: one read for the rows shown');
        $this->assertLessThanOrEqual(8, $forMany);
    }
}
