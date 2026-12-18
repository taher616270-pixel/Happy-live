<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Boundaries;
use App\Support\LegacyWeekSetting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The freeze-the-open-week migration carries its own copy of the arithmetic of Boundaries (planCutover, cutoverFrom) and of the reader of the old week
 * (LegacyWeekSetting::read), because a migration is shipped alone and names no application code. The copies must answer exactly what the originals answer,
 * on the same inputs: a change to an original that the copy does not follow fails here.
 */
final class FreezeMigrationCopiesAgreeWithTheOriginalsTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'database/migrations/2026_12_03_100000_freeze_the_open_week_once_for_the_fixed_sunday_week.php';

    private function copy(string $method, mixed ...$args): mixed
    {
        $migration = require base_path(self::MIGRATION);

        return (new \ReflectionMethod($migration, $method))->invoke($migration, ...$args);
    }

    public function test_plan_cutover_agrees_for_every_old_first_day_on_every_day_of_three_weeks(): void
    {
        $checked = 0;
        for ($offset = 0; $offset < 21; $offset++) {
            $now = Carbon::parse('2026-11-29 13:45:10', 'UTC')->addDays($offset);
            foreach ([-1, 0, 1, 2, 3, 4, 5, 6, 7] as $oldStartDay) {
                $this->assertSame(Boundaries::planCutover($now, $oldStartDay), $this->copy('planCutover', $now, $oldStartDay), $now->toDateString() . " old start {$oldStartDay}");
                $checked++;
            }
        }
        $this->assertSame(189, $checked);
    }

    public function test_cutover_from_agrees_for_old_weeks_of_any_length_and_any_day(): void
    {
        foreach (['2026-11-22', '2026-11-25', '2026-11-28', '2026-12-02'] as $start) {
            foreach ([0, 3, 6, 9] as $length) {
                $from = Carbon::parse($start, 'UTC');
                $to = $from->copy()->addDays($length);
                $this->assertSame(Boundaries::cutoverFrom($from, $to), $this->copy('cutoverFrom', $from, $to), "{$start} + {$length}");
            }
        }
    }

    public function test_the_old_week_read_agrees_for_every_stored_shape(): void
    {
        if (Schema::hasTable(LegacyWeekSetting::BACKUP) && DB::table(LegacyWeekSetting::BACKUP)->count() > 0) {
            $this->markTestSkipped('this database holds the backup of the retired week settings: both readers answer from it');
        }
        $shapes = [
            [null, null],
            ['saturday', 'friday'],
            ['SaTuRdAy', null],
            [null, 'thursday'],
            ['monday', 'sunday'],
            ['not a day', 'friday'],
            ['  tuesday ', ''],
        ];
        foreach ($shapes as [$start, $end]) {
            DB::table('settings')->whereIn('key', ['week_start', 'week_end'])->delete();
            foreach (['week_start' => $start, 'week_end' => $end] as $key => $value) {
                if ($value !== null) {
                    DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $this->assertSame(LegacyWeekSetting::read(), $this->copy('legacyWeek'), json_encode([$start, $end]));
        }
    }

    public function test_the_menu_dot_migration_writes_the_same_settled_marker_as_menu_new_dot_and_only_once(): void
    {
        $migration = require base_path('database/migrations/2026_12_09_100000_add_is_new_to_admin_menu.php');
        $settle = new \ReflectionMethod($migration, 'settle');

        DB::table('settings')->where('key', \App\Support\MenuNewDot::SETTLED_KEY)->delete();
        $settle->invoke($migration);
        $copyRow = DB::table('settings')->where('key', 'menu_settled_at')->first();

        DB::table('settings')->where('key', 'menu_settled_at')->delete();
        \App\Support\MenuNewDot::forgetSettled();
        \App\Support\MenuNewDot::settle();
        $originalRow = DB::table('settings')->where('key', \App\Support\MenuNewDot::SETTLED_KEY)->first();

        $this->assertSame('menu_settled_at', \App\Support\MenuNewDot::SETTLED_KEY);
        $this->assertSame(array_keys((array) $originalRow), array_keys((array) $copyRow), 'the same columns are written');
        $this->assertNotNull($copyRow->value);

        $settle->invoke($migration);
        $this->assertSame(1, DB::table('settings')->where('key', 'menu_settled_at')->count(), 'a second call writes nothing');
    }
}
