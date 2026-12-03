<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\OverviewStats;
use App\Helpers\Common;
use App\helper\TimeHelper;
use App\Models\Setting;
use App\Models\User;
use App\Support\ActiveUsers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Who is active (App\Support\ActiveUsers). Today is fixed at Wednesday 2026-11-25 and the panel week starts on Sunday (the default): this week = Nov 22..25,
 * the month = the weeks Nov 1-7, 8-14, 15-21 and 22-25; last week = Nov 15..21; last month = October.
 */
class OverviewUsersCardsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 14:00:00');
        DB::table('user_activity_days')->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staleWeekRow(): void
    {
        Common::withGuardedKeyWrite(fn () => Setting::updateOrCreate(['key' => 'week_start'], ['value' => 'monday']));
        Cache::flush();
    }

    private function user(): User
    {
        return User::factory()->create(['created_at' => '2026-01-01 00:00:00']);
    }

    /** @param list<string> $days */
    private function opens(User $user, array $days): User
    {
        foreach ($days as $d) {
            DB::table('user_activity_days')->insertOrIgnore(['user_id' => $user->id, 'day' => $d, 'platform' => 'android', 'app_version' => 1, 'created_at' => now()]);
        }

        return $user;
    }

    private function days(string $from, string $to): array
    {
        $out = [];
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    private function figures(): array
    {
        Cache::flush();

        return OverviewStats::users(fn ($q) => $q);
    }

    public function test_the_week_starts_on_sunday(): void
    {
        $this->assertSame('2026-11-22', ActiveUsers::range('w')[0]->toDateString());
        $this->assertSame(['2026-11-15', '2026-11-21'], array_map(fn ($d) => $d->toDateString(), ActiveUsers::range('w', 1)));
        $this->assertSame('2026-11-01', ActiveUsers::range('m')[0]->toDateString());
        $this->assertSame(['2026-10-01', '2026-10-31'], array_map(fn ($d) => $d->toDateString(), ActiveUsers::range('m', 1)));
        $this->staleWeekRow();
        $this->assertSame('2026-11-22', ActiveUsers::range('w')[0]->toDateString(), 'an old row of the retired setting is not read');
    }

    public function test_today_counts_whoever_opened_the_app_today_once_however_many_rows(): void
    {
        $this->opens($this->user(), ['2026-11-25']);
        $this->opens($this->user(), ['2026-11-24']);

        $this->assertSame(1, $this->figures()['active']['d']['value']);
    }

    public function test_the_week_needs_every_day_from_its_start_6_of_7_days_is_not_active(): void
    {
        $this->opens($this->user(), $this->days('2026-11-22', '2026-11-25'));
        $this->opens($this->user(), ['2026-11-22', '2026-11-24', '2026-11-25']);                  // missed Monday
        $this->opens($this->user(), $this->days('2026-11-15', '2026-11-21'));                      // last week, all 7
        $this->opens($this->user(), $this->days('2026-11-15', '2026-11-20'));                      // last week, 6 of 7

        $f = $this->figures();
        $this->assertSame(1, $f['active']['w']['value']);
        $this->assertSame(0, $f['active']['w']['change']);   // last week: one (the full one), this week: one
    }

    public function test_a_stale_week_row_changes_nothing(): void
    {
        $this->staleWeekRow();
        $this->opens($this->user(), $this->days('2026-11-23', '2026-11-25'));
        $this->assertSame(0, $this->figures()['active']['w']['value']);   // Sunday-based: the 22nd is missing, whatever an old row says
    }

    public function test_the_month_needs_a_day_in_every_week_from_the_first_until_today(): void
    {
        $this->opens($this->user(), ['2026-11-03', '2026-11-10', '2026-11-17', '2026-11-25']);   // one in each of the 4 weeks
        $this->opens($this->user(), ['2026-11-03', '2026-11-10', '2026-11-25']);                  // nothing in Nov 15-21
        $this->opens($this->user(), $this->days('2026-11-01', '2026-11-21'));                     // nothing in Nov 22-25

        $this->assertSame(1, $this->figures()['active']['m']['value']);
    }

    public function test_the_change_is_against_the_whole_period_before_by_the_same_rule_and_empty_when_there_was_none(): void
    {
        $a = $this->opens($this->user(), $this->days('2026-11-22', '2026-11-25'));
        $this->opens($a, $this->days('2026-10-01', '2026-10-31'));                                // all October
        $b = $this->opens($this->user(), $this->days('2026-11-22', '2026-11-25'));
        $this->opens($b, ['2026-10-01', '2026-10-05', '2026-10-12', '2026-10-20']);               // October, but nothing in the week of the 25th
        $this->opens($this->user(), [...$this->days('2026-11-01', '2026-11-20'), ...$this->days('2026-11-22', '2026-11-25')]);   // November, all but the 21st

        $f = $this->figures();
        $this->assertSame(3, $f['active']['w']['value']);
        $this->assertNull($f['active']['w']['change']);                                           // nobody opened every day of last week: no percentage
        $this->assertSame(1, $f['active']['m']['value']);
        $this->assertSame(0, $f['active']['m']['change']);                                        // October: only a, November: only the third
    }

    public function test_the_day_is_compared_with_yesterday(): void
    {
        $this->opens($this->user(), ['2026-11-24', '2026-11-25']);
        $this->opens($this->user(), ['2026-11-25']);

        $f = $this->figures();
        $this->assertSame(2, $f['active']['d']['value']);
        $this->assertSame(100, $f['active']['d']['change']);   // 1 yesterday -> 2 today
    }

    public function test_a_deleted_account_that_was_active_still_counts(): void
    {
        $soft = $this->opens($this->user(), $this->days('2026-11-01', '2026-11-25'));
        $soft->delete();
        $hard = $this->opens($this->user(), $this->days('2026-11-01', '2026-11-25'));
        $hard->forceDelete();
        $this->opens($this->user(), $this->days('2026-11-01', '2026-11-25'));

        $f = $this->figures();
        $this->assertSame(3, $f['active']['d']['value']);
        $this->assertSame(3, $f['active']['w']['value']);
        $this->assertSame(3, $f['active']['m']['value']);
    }

    public function test_the_other_cards_still_count_only_existing_people(): void
    {
        // what other tests left committed in a shared test database (accounts, online ones) is counted too: the figures are compared with the ones taken first
        $before = $this->figures();
        $real = $this->user();
        $real->forceFill(['online' => 1, 'last_seen_at' => now()])->saveQuietly();
        $gone = $this->user();
        $gone->forceFill(['online' => 1, 'last_seen_at' => now(), 'created_at' => now()->subDay()])->saveQuietly();
        $gone->delete();

        $f = $this->figures();
        $this->assertSame($before['total'] + 1, $f['total']);
        $this->assertSame($before['new']['m']['value'], $f['new']['m']['value']);
        $this->assertSame($before['online'] + 1, $f['online']);
        $this->assertSame($before['accounts']['deleted'] + 1, $f['accounts']['deleted']);
    }
}
