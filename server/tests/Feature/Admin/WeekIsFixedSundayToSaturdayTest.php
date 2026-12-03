<?php

namespace Tests\Feature\Admin;

use App\helper\TimeHelper;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * The week is Sunday to Saturday on every server and in every language (#1314). The base fixes it in one place (App\Support\FixedWeek) and no
 * code of the base reads the two retired settings (LegacyWeekSetting and RetireWeekSettings are the only ones, for the freeze scripts).
 */
class WeekIsFixedSundayToSaturdayTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->locale = app()->getLocale();
    }

    protected function tearDown(): void
    {
        app()->setLocale($this->locale);
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function locales(): array
    {
        return ['english' => ['en'], 'arabic' => ['ar'], 'a language the app does not ship' => ['fr']];
    }

    /** @dataProvider locales */
    public function test_the_week_of_a_date_starts_on_sunday_in_every_language(string $locale): void
    {
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $wednesday = Carbon::parse('2026-11-25 14:00:00');
        $this->assertSame('2026-11-22', $wednesday->copy()->startOfWeek()->toDateString(), "start of the week in {$locale}");
        $this->assertSame('2026-11-28', $wednesday->copy()->endOfWeek()->toDateString(), "end of the week in {$locale}");

        $sunday = Carbon::parse('2026-11-22 00:00:00');
        $this->assertSame('2026-11-22', $sunday->copy()->startOfWeek()->toDateString(), 'a Sunday is the first day of its own week');
        $saturday = Carbon::parse('2026-11-28 23:59:59');
        $this->assertSame('2026-11-22', $saturday->copy()->startOfWeek()->toDateString(), 'a Saturday is the last day of the week that began on the Sunday before');
    }

    public function test_the_week_stays_sunday_after_the_app_switches_language(): void
    {
        foreach (['ar', 'en', 'fr', 'en'] as $locale) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
            $this->assertSame(0, Carbon::parse('2026-11-25')->firstWeekDay, $locale);
        }
    }

    public function test_the_time_helper_is_fixed_and_agrees_with_carbon(): void
    {
        $this->assertSame('SUNDAY', TimeHelper::weekStart());
        $this->assertSame('SATURDAY', TimeHelper::weekEnd());
        $day = Carbon::parse('2026-11-25');
        $this->assertSame('2026-11-22', $day->copy()->startOfWeek(TimeHelper::startOfWeekConst())->toDateString());
        $this->assertSame('2026-11-28', $day->copy()->endOfWeek(TimeHelper::endOfWeekConst())->toDateString());
    }

    public function test_the_base_never_names_the_two_settings(): void
    {
        $root = base_path();
        $hits = [];
        foreach ([$root . '/app', $root . '/resources/views', $root . '/routes', $root . '/config'] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! in_array($file->getExtension(), ['php'], true)) {
                    continue;
                }
                // the one reader of the OLD week, for the one-off scripts that freeze the week open at the change
                if (preg_match('~app/(Support/(LegacyWeekSetting|RetireWeekSettings)|Services/Settings/SensitiveKeyGuard)\.php$~', str_replace(chr(92), '/', $file->getPathname()))) {
                    continue;
                }
                if (preg_match('/week_start|week_end/', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = str_replace(chr(92), '/', substr($file->getPathname(), strlen($root) + 1));
                }
            }
        }

        $this->assertSame([], $hits, 'the week is fixed: no code of the base reads or names the two settings');
    }
}
