<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Services\Settings\SensitiveKeyGuard;
use App\Support\RetireWeekSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The retired week keys and the two freeze marks are not writable from the settings page or any generic saver (#1314): a mark written by hand would let
 * the retiring run before the week was frozen, and week_start written back would be a second week.
 */
class WeekKeysAreProtectedTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, array{0: string}> */
    public static function keys(): array
    {
        return [
            'week_start' => ['week_start'],
            'week_end' => ['week_end'],
            'ranking mark' => ['week_freeze_done_at.ranking'],
            'salary mark' => ['week_freeze_done_at.salary'],
            'upper case' => ['WEEK_START'],
        ];
    }

    /** @dataProvider keys */
    public function test_the_key_is_protected_and_a_plain_write_is_refused(string $key): void
    {
        $this->assertTrue(SensitiveKeyGuard::isProtected($key));
        $before = DB::table('settings')->whereRaw('LOWER(`key`) = ?', [strtolower($key)])->count();

        try {
            Setting::updateOrCreate(['key' => $key], ['value' => '2099-01-01 00:00:00']);
            $this->fail('a protected key was written outside the sanctioned path');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Protected key write blocked', $e->getMessage());
        }
        $this->assertSame($before, DB::table('settings')->whereRaw('LOWER(`key`) = ?', [strtolower($key)])->count(), 'no row was added');
        $this->assertNotSame('2099-01-01 00:00:00', DB::table('settings')->whereRaw('LOWER(`key`) = ?', [strtolower($key)])->value('value'));
    }

    public function test_the_sanctioned_path_still_writes_a_mark(): void
    {
        $key = RetireWeekSettings::FREEZE_MARKS[0];
        SensitiveKeyGuard::withGuardedKeyWrite(fn () => Setting::updateOrCreate(['key' => $key], ['value' => '2026-11-27 00:00:00']));

        $this->assertSame('2026-11-27 00:00:00', DB::table('settings')->where('key', $key)->value('value'));
    }
}
