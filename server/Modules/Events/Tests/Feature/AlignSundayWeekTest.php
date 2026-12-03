<?php

namespace Modules\Events\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\EventPk\Entities\PkEvent;
use Modules\Events\Entities\WeeklyStar;
use Modules\Events\Support\SundayStart;
use Tests\TestCase;

/**
 * The weekly rounds start on Sunday (owner 11-27, the week runs Sunday to Saturday): `events:align-sunday-week` ends the running rounds on the
 * Sunday 2026-11-29 (Saturday night) and puts the prepared ones on Sundays; the round that is "current" on the day one ends and the next starts is the new one.
 * Real rows through the real command.
 */
class AlignSundayWeekTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 12:00:00')); // a Wednesday
        DB::table('weekly_stars')->delete();
        if (Schema::hasTable('pk_events')) {
            DB::table('pk_events')->delete();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function star(string $type, string $start, string $end, bool $deleted = false): int
    {
        return DB::table('weekly_stars')->insertGetId([
            'type' => $type, 'start_date' => $start, 'end_date' => $end, 'deleted_at' => $deleted ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pk(string $start, string $end): int
    {
        return DB::table('pk_events')->insertGetId(['start_date' => $start, 'end_date' => $end, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{0: string, 1: string} */
    private function dates(string $table, int $id): array
    {
        $row = DB::table($table)->where('id', $id)->first();

        return [Carbon::parse($row->start_date)->toDateString(), Carbon::parse($row->end_date)->toDateString()];
    }

    private function align(string ...$options): array
    {
        $args = [];
        foreach ($options as $o) {
            $args[$o] = true;
        }
        $code = Artisan::call('events:align-sunday-week', $args);

        return [$code, Artisan::output()];
    }

    public function test_a_star_cp_and_pk_round_that_started_on_wednesday_ends_saturday_night_the_sunday_after(): void
    {
        $star = $this->star('weekly_star', '2026-11-25', '2026-12-02');
        $cp = $this->star('weekly_cp', '2026-11-25', '2026-12-02');
        $this->assertTrue(Schema::hasTable('pk_events'), 'the pk table is part of the events install');
        $pk = $this->pk('2026-11-25', '2026-12-02');

        [$code] = $this->align('--apply');

        $this->assertSame(0, $code);
        $this->assertSame(['2026-11-25', '2026-11-29'], $this->dates('weekly_stars', $star), 'the start stays, the end is Sunday 11-29 00:00 = Saturday night');
        $this->assertSame(['2026-11-25', '2026-11-29'], $this->dates('weekly_stars', $cp));
        $this->assertSame(['2026-11-25', '2026-11-29'], $this->dates('pk_events', $pk));
    }

    public function test_dry_prints_the_change_and_writes_nothing(): void
    {
        $star = $this->star('weekly_star', '2026-11-25', '2026-12-02');
        $before = DB::table('weekly_stars')->where('id', $star)->first();

        [$code, $out] = $this->align('--dry');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('2026-12-02 -> 2026-11-29', $out);
        $this->assertStringContainsString('DRY', $out);
        $this->assertEquals($before, DB::table('weekly_stars')->where('id', $star)->first());
    }

    public function test_the_second_apply_changes_nothing_more(): void
    {
        $this->star('weekly_star', '2026-11-25', '2026-12-02');
        $this->star('weekly_star', '2026-12-03', '2026-12-10'); // prepared, not a Sunday
        $this->align('--apply');
        $after = DB::table('weekly_stars')->orderBy('id')->get(['id', 'start_date', 'end_date'])->toArray();

        [$code, $out] = $this->align('--apply');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Nothing to change', $out);
        $this->assertEquals($after, DB::table('weekly_stars')->orderBy('id')->get(['id', 'start_date', 'end_date'])->toArray());
    }

    public function test_the_prepared_rounds_after_it_go_onto_sundays_one_week_after_the_other(): void
    {
        $this->star('weekly_star', '2026-11-25', '2026-12-02');
        $a = $this->star('weekly_star', '2026-12-03', '2026-12-10'); // Thursday -> Sunday 12-06
        $b = $this->star('weekly_star', '2026-12-06', '2026-12-13'); // a Sunday that the first one now takes -> 12-13
        $c = $this->star('weekly_star', '2026-12-20', '2026-12-27'); // already a Sunday, left where it is

        $this->align('--apply');

        $this->assertSame(['2026-12-06', '2026-12-13'], $this->dates('weekly_stars', $a));
        $this->assertSame(['2026-12-13', '2026-12-20'], $this->dates('weekly_stars', $b));
        $this->assertSame(['2026-12-20', '2026-12-27'], $this->dates('weekly_stars', $c));
    }

    public function test_with_no_prepared_round_none_is_made_and_a_round_already_ending_on_the_target_is_left(): void
    {
        $on = $this->star('weekly_star', '2026-11-22', '2026-11-29');

        [$code, $out] = $this->align('--apply');

        $this->assertSame(0, $code);
        $this->assertSame(['2026-11-22', '2026-11-29'], $this->dates('weekly_stars', $on));
        $this->assertSame(1, DB::table('weekly_stars')->count());
        $this->assertStringContainsString('Nothing to change', $out);
    }

    public function test_a_deleted_round_is_left_alone_and_each_kind_is_moved_by_its_own_chain(): void
    {
        $gone = $this->star('weekly_star', '2026-11-25', '2026-12-02', true);
        $cp = $this->star('weekly_cp', '2026-12-02', '2026-12-09'); // prepared CP round (a Wednesday)
        $this->star('weekly_star', '2026-12-06', '2026-12-13');    // a star round on 12-06 does not push the CP one

        $this->align('--apply');

        $this->assertSame(['2026-11-25', '2026-12-02'], $this->dates('weekly_stars', $gone));
        $this->assertSame(['2026-12-06', '2026-12-13'], $this->dates('weekly_stars', $cp));
    }

    public function test_both_or_none_of_the_options_and_a_target_that_is_not_a_sunday_are_refused(): void
    {
        $star = $this->star('weekly_star', '2026-11-25', '2026-12-02');

        $this->assertSame(2, $this->align()[0]);
        $this->assertSame(2, $this->align('--dry', '--apply')[0]);
        $this->assertSame(2, Artisan::call('events:align-sunday-week', ['--apply' => true, '--to' => '2026-11-30']));
        $this->assertSame(['2026-11-25', '2026-12-02'], $this->dates('weekly_stars', $star));
    }

    public function test_on_the_day_a_round_ends_the_new_one_is_the_current_one(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 00:00:00')); // the Sunday midnight: the old round's end and the new one's start are the same moment
        $old = $this->star('weekly_star', '2026-11-22', '2026-11-29');
        $new = $this->star('weekly_star', '2026-11-29', '2026-12-06');
        $oldPk = $this->pk('2026-11-22', '2026-11-29');
        $newPk = $this->pk('2026-11-29', '2026-12-06');

        $this->assertSame($new, WeeklyStar::currentEvent()->weeklyStar()->newestFirst()->first()->id);
        $this->assertSame($newPk, PkEvent::currentEvent()->newestFirst()->first()->id);
        $this->assertCount(2, WeeklyStar::currentEvent()->weeklyStar()->get(), 'both are current on that day, which is why the order matters');
        $this->assertLessThan($new, $old);
        $this->assertLessThan($newPk, $oldPk);
    }

    public function test_every_place_that_reads_the_one_current_round_takes_the_newest(): void
    {
        $root = dirname(__DIR__, 3);
        $files = [
            'EventWeeklyCp/Repositories/WeeklyCpRepository.php',
            'EventPk/Http/Controllers/PkEventController.php',
            'EventPk/Http/Controllers/web/PkEventPageController.php',
            'EventPk/Services/PkEventAnswers.php',
            'EventWeeklyStar/Http/Controllers/web/WeeklyStarPageController.php',
            'Events/Support/EventHubWindows.php',
        ];
        foreach ($files as $file) {
            $source = file_get_contents($root . '/' . $file);
            preg_match_all('/currentEvent\(\).{0,220}?->first\(\)/s', $source, $m);
            $this->assertNotEmpty($m[0], $file . ' reads the one current round');
            foreach ($m[0] as $chain) {
                $this->assertStringContainsString('newestFirst()', $chain, $file . ': ' . preg_replace('/\s+/', ' ', $chain));
            }
        }
    }

    public function test_the_start_date_rule_takes_a_sunday_and_refuses_the_other_days_but_lets_an_unchanged_start_be(): void
    {
        $check = fn (string $value, ?string $current = null) => Validator::make(['d' => $value], ['d' => [SundayStart::rule($current)]])->passes();

        $this->assertTrue($check('2026-11-29'));
        $this->assertFalse($check('2026-11-30'), 'Monday');
        $this->assertFalse($check('2026-12-05'), 'Saturday');
        $this->assertFalse($check('not a date'));
        $this->assertFalse($check('2026-12-03', '2026-11-25'), 'a changed start still has to be a Sunday');
        $this->assertTrue($check('2026-11-25', '2026-11-25'), 'editing another field of a round whose start is not a Sunday yet');
        $this->assertSame('2026-11-29', SundayStart::onOrAfter('2026-11-29 15:00')->toDateString());
        $this->assertSame('2026-11-29', SundayStart::onOrAfter('2026-11-25')->toDateString());
        $this->assertSame('2026-12-06', SundayStart::onOrAfter('2026-11-30')->toDateString());
    }
}
