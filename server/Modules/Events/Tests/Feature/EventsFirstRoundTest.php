<?php

namespace Modules\Events\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Tests\TestCase;

/**
 * An install plants no rounds and no prizes (they are the admin's). The scheduled commands open the first round, empty, when there is none,
 * and a round with no prizes (and no gifts) ends without anyone getting anything and without an error.
 */
class EventsFirstRoundTest extends TestCase
{
    use DatabaseTransactions;

    private function noRounds(): void
    {
        DB::table('weekly_stars')->whereIn('type', ['weekly_star', 'weekly_cp'])->delete();
    }

    public function test_the_weekly_star_update_opens_the_first_round_empty_when_there_is_none(): void
    {
        $this->noRounds();

        $this->assertSame(0, Artisan::call('weekly-star-update'));

        $round = WeeklyStar::where('type', 'weekly_star')->get();
        $this->assertCount(1, $round);
        $this->assertSame(\Modules\Events\Support\SundayStart::onOrAfter(now())->toDateString(), $round[0]->getRawOriginal('start_date'), 'a round starts on a Sunday (the week runs Sunday to Saturday)');
        $this->assertSame(0, DB::table('rewards')->where('weekly_star_id', $round[0]->id)->count(), 'no prize');
        $this->assertSame(0, DB::table('weekly_star_gifts')->where('weekly_star_id', $round[0]->id)->count(), 'no gift link');

        Artisan::call('weekly-star-update');
        $this->assertSame(1, WeeklyStar::where('type', 'weekly_star')->count(), 'a second run opens nothing more');
    }

    public function test_the_weekly_cp_command_opens_the_first_round_empty_when_there_is_none(): void
    {
        $this->noRounds();

        $this->assertSame(0, Artisan::call('weekly-cp-winner'));

        $round = WeeklyStar::where('type', 'weekly_cp')->get();
        $this->assertCount(1, $round);
        $this->assertSame(0, DB::table('weekly_cp_gifts')->where('weekly_cp_id', $round[0]->id)->count(), 'no prize');
        $this->assertSame(0, DB::table('weekly_star_gifts')->where('weekly_star_id', $round[0]->id)->count(), 'no gift link');

        Artisan::call('weekly-cp-winner');
        $this->assertSame(1, WeeklyStar::where('type', 'weekly_cp')->count(), 'a second run opens nothing more');
    }

    public function test_a_weekly_star_round_with_no_prizes_ends_with_no_winner_and_no_error(): void
    {
        $this->noRounds();
        WeeklyStar::create(['type' => 'weekly_star', 'start_date' => now()->subWeek()->toDateString()]);

        $this->assertSame(0, Artisan::call('weekly-star-winner'));

        $this->assertSame(0, DB::table('winners')->count());
        $this->assertSame(0, DB::table('winner_rewards')->count());
    }

    public function test_a_weekly_cp_round_with_no_prizes_ends_with_no_winner_and_opens_the_next_week(): void
    {
        $this->noRounds();
        WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->subWeek()->toDateString()]);

        $this->assertSame(0, Artisan::call('weekly-cp-winner'));

        $this->assertSame(0, DB::table('weekly_cp_winners')->count());
        $this->assertSame(0, DB::table('cp_winner_rewards')->count());
        $this->assertSame(2, WeeklyStar::where('type', 'weekly_cp')->count(), 'the ended round and the next week');
    }
}
