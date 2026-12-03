<?php

namespace Modules\Events\Tests\Feature\EventWeeklyCp;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\CP\Ports\CoupleGiftTotals;
use Modules\CP\Ports\CoupleTotal;
use Modules\Events\Entities\WeeklyStar;
use Modules\Events\Tests\Support\FakeCoupleGiftTotals;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The weekly CP winner command no longer reads cps / gift_logs.cp_id: it asks the couples feature's CoupleGiftTotals port for the top 3
 * couples of the event and writes a winner row for each. The last day of the event counts (the window is [start, end + 1 day)).
 *
 * A fake port answers, so the test pins what the event hands to the port and what it does with the answer, not how the couples feature ranks.
 */
final class WeeklyCpWinnerRanksThroughThePortTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    protected function setUp(): void
    {
        parent::setUp();
        // not today's date: the window the command asks for depends on the day it runs; a Sunday, the day the next round opens on (owner 11-27, the week is Sunday to Saturday)
        Carbon::setTestNow(Carbon::parse('2026-11-29 00:05:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @var list<array{0:string,1:string,2:list<int>,3:int}> */
    private array $asked = [];

    /** @param list<CoupleTotal> $answer */
    private function bindPort(array $answer): void
    {
        $this->asked = [];
        $log = function (array $row): void {
            $this->asked[] = $row;
        };
        $this->app->instance(CoupleGiftTotals::class, new class($answer, $log) extends FakeCoupleGiftTotals {
            public function __construct(private array $answer, private \Closure $log)
            {
            }

            public function topCouples(\DateTimeInterface $from, \DateTimeInterface $to, array $giftIds, int $limit): array
            {
                ($this->log)([$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s'), array_values($giftIds), $limit]);

                return $this->answer;
            }

            public function rankOf(int $cpId, \DateTimeInterface $from, \DateTimeInterface $to, array $giftIds): ?int
            {
                return null;
            }
        });
    }

    private function user(string $name): int
    {
        return $this->fillRow('users', ['name' => $name, 'uid' => 'WC' . random_int(100000, 999999), 'coin_balance' => 0, 'new_gift' => 0]);
    }

    /** a weekly CP event that ends today, with its gifts */
    private function eventEndingToday(): WeeklyStar
    {
        if (! \App\Support\FeatureSwitch::isOn('gifts')) {
            $this->markTestSkipped('The gifts feature is switched off on this server (app_features.gifts = 0): the events pick their gifts through it.');
        }
        $event = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->subDays(7)->toDateString(), 'end_date' => now()->toDateString()]);
        $gifts = [$this->fillRow('gifts'), $this->fillRow('gifts')];
        $event->gifts()->sync($gifts);

        return $event;
    }

    public function test_the_top_couples_come_from_the_port_for_the_whole_last_day_and_become_the_winners(): void
    {
        $event = $this->eventEndingToday();
        [$a, $b, $c, $d] = [$this->user('A'), $this->user('B'), $this->user('C'), $this->user('D')];
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500), new CoupleTotal(11, $c, $d, 'lovely', 300)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertCount(1, $this->asked, 'one question to the couples feature');
        [$from, $to, $giftIds, $limit] = $this->asked[0];
        $this->assertSame(now()->subDays(7)->toDateString() . ' 00:00:00', $from);
        // a round whose last day is today: that day belongs to the round that opens today, so the window stops at the start of today
        $this->assertSame('2026-11-29 00:00:00', $to, 'end exclusive: the window stops at the start of the last day when the last day is today');
        $this->assertEqualsCanonicalizing($event->gifts()->pluck('gifts.id')->all(), $giftIds);
        $this->assertSame(50, $limit, 'more couples than the podium: a person who is in two couples keeps his best one and the next couple takes the place');

        $rows = DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->orderBy('level')->get();
        $this->assertSame([1, 2], $rows->pluck('level')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([[$a, $b, 500], [$c, $d, 300]], $rows->map(fn ($r) => [(int) $r->user_one_id, (int) $r->user_two_id, (int) $r->total_price])->all());
        $this->assertSame(['lovely', 'lovely'], $rows->pluck('type_relation')->all());

        $next = WeeklyStar::where('type', 'weekly_cp')->where('id', '<>', $event->id)->latest('id')->first();
        $this->assertNotNull($next, 'the next week is opened');
        $this->assertSame(now()->toDateString(), substr((string) $next->start_date, 0, 10));
        $this->assertEqualsCanonicalizing($event->gifts()->pluck('gifts.id')->all(), $next->gifts()->pluck('gifts.id')->all());
    }

    public function test_a_round_that_ended_earlier_counts_its_whole_last_day(): void
    {
        $event = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => '2026-11-15', 'end_date' => '2026-11-21']);
        $event->gifts()->sync([$this->fillRow('gifts')]);
        $this->bindPort([]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertSame('2026-11-15 00:00:00', $this->asked[0][0]);
        $this->assertSame('2026-11-22 00:00:00', $this->asked[0][1], 'end exclusive: the last day (21st, a Saturday) counts whole; a round that ends on a Sunday hands that Sunday to the next round (the first test)');
    }

    public function test_a_couple_that_already_won_is_not_written_twice(): void
    {
        $event = $this->eventEndingToday();
        [$a, $b] = [$this->user('A'), $this->user('B')];
        $this->bindPort([new CoupleTotal(10, $a, $b, 'lovely', 500)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);
        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertSame(1, DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->count());
    }

    public function test_no_event_ending_today_asks_nobody(): void
    {
        WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString()]);
        $this->bindPort([new CoupleTotal(10, 1, 2, 'lovely', 5)]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertSame([], $this->asked);
    }

    public function test_an_empty_podium_writes_no_winner_but_still_opens_the_next_week(): void
    {
        $event = $this->eventEndingToday();
        $weeks = WeeklyStar::where('type', 'weekly_cp')->count(); // a server may already have a week of its own: count what the run adds
        $this->bindPort([]);

        $this->artisan('weekly-cp-winner')->assertExitCode(0);

        $this->assertSame(0, DB::table('weekly_cp_winners')->where('weekly_cp_id', $event->id)->count());
        $this->assertSame($weeks + 1, WeeklyStar::where('type', 'weekly_cp')->count());
    }
}
