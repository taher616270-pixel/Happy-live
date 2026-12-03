<?php

namespace Modules\Events\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The weekly star and PK rounds open on the Sunday (owner 11-27, the week runs Sunday to Saturday): a round that ended on another day is followed
 * by the next Sunday, and the day between has no round. The cases are the real servers' of 11-27 (a round that ended on the Friday, a PK round that
 * ended days ago with nothing after it). Real rows through the real commands.
 */
class WeeklyRoundsOpenOnSundayTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-27 09:00:00')); // Friday
        DB::table('weekly_stars')->delete();
        $this->assertTrue(Schema::hasTable('pk_events'), 'the pk table is part of the events install');
        DB::table('pk_events')->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rounds(string $table, ?string $type = null): array
    {
        return DB::table($table)->when($type, fn ($q) => $q->where('type', $type))->orderBy('start_date')->get()
            ->map(fn ($r) => [Carbon::parse($r->start_date)->toDateString(), Carbon::parse($r->end_date)->toDateString()])->all();
    }

    private function star(string $start, string $end, string $type = 'weekly_star'): int
    {
        return DB::table('weekly_stars')->insertGetId(['type' => $type, 'start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pk(string $start, string $end): int
    {
        return DB::table('pk_events')->insertGetId(['start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_star_round_that_ends_on_the_friday_is_followed_by_the_sunday_and_not_by_the_friday(): void
    {
        $this->star('2026-11-20', '2026-11-27');

        Artisan::call('weekly-star-update');
        Artisan::call('weekly-star-update');

        $this->assertSame([['2026-11-20', '2026-11-27'], ['2026-11-29', '2026-12-06']], $this->rounds('weekly_stars', 'weekly_star'));
    }

    public function test_a_star_round_that_ends_on_a_sunday_is_followed_by_that_sunday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 00:05:00'));
        $this->star('2026-11-22', '2026-11-29');

        Artisan::call('weekly-star-update');

        $this->assertSame([['2026-11-22', '2026-11-29'], ['2026-11-29', '2026-12-06']], $this->rounds('weekly_stars', 'weekly_star'));
    }

    public function test_a_pk_round_that_ends_today_on_the_friday_is_followed_by_the_sunday_once(): void
    {
        $this->pk('2026-11-20', '2026-11-27');

        Artisan::call('pk-event-update');
        Artisan::call('pk-event-update');
        Carbon::setTestNow(Carbon::parse('2026-11-28 00:05:00')); // the Saturday: still nothing more
        Artisan::call('pk-event-update');

        $this->assertSame([['2026-11-20', '2026-11-27'], ['2026-11-29', '2026-12-06']], $this->rounds('pk_events'));
    }

    public function test_a_pk_round_that_ended_days_ago_with_nothing_after_it_is_caught_up_to_the_sunday(): void
    {
        $this->pk('2026-11-19', '2026-11-26');

        Artisan::call('pk-event-update');
        Artisan::call('pk-event-update');

        $this->assertSame([['2026-11-19', '2026-11-26'], ['2026-11-29', '2026-12-06']], $this->rounds('pk_events'));
    }

    public function test_the_four_servers_of_11_27_end_up_on_the_sunday_week(): void
    {
        // Tego: a star round that ends today and a prepared one that starts on the Saturday; a PK round that ends today; a CP round does not exist
        $tegoEnded = $this->star('2026-11-20', '2026-11-27');
        $tegoPrepared = $this->star('2026-11-28', '2026-12-05');
        // Snapy / Nou: a star round that runs through the Sunday; a PK round that ended days ago
        $running = $this->star('2026-11-26', '2026-12-03', 'weekly_star');
        $this->pk('2026-11-19', '2026-11-26');

        $code = Artisan::call('events:align-sunday-week', ['--apply' => true]);

        $this->assertSame(0, $code);
        $this->assertSame(['2026-11-20', '2026-11-27'], $this->datesOf($tegoEnded), 'the round that ends on the Friday stays as it is');
        $this->assertSame(['2026-11-29', '2026-12-06'], $this->datesOf($tegoPrepared), 'the prepared one is moved to the Sunday, not deleted');
        $this->assertSame(['2026-11-26', '2026-11-29'], $this->datesOf($running), 'the running one ends on Saturday night');
        $this->assertSame([], $this->rounds('weekly_stars', 'weekly_cp'), 'no CP round is opened by the move');
        $this->assertSame([['2026-11-19', '2026-11-26']], $this->rounds('pk_events'), 'the move makes no round: the PK command does, on the Sunday');
    }

    private function datesOf(int $id): array
    {
        $row = DB::table('weekly_stars')->where('id', $id)->first();

        return [Carbon::parse($row->start_date)->toDateString(), Carbon::parse($row->end_date)->toDateString()];
    }
}
