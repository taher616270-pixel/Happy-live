<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use PHPUnit\Framework\TestCase;

/**
 * The week of a target is asked from ONE place: Modules\AgencyApp\Support\TargetPeriod::bounds(). It is the week of App\Support\Boundaries less the days
 * already inside a closed weekly window (target_earning_window_closes), so a day that was paid is paid once whatever the order the code and the cutover
 * reached a server in (Nuo: 11-28 was closed as a window of its own). A file of the agencies or the targets that asks Boundaries for the week itself skips
 * that read and counts days a closed window already holds. The day and the month are not the week's problem: they may come from Boundaries anywhere.
 */
final class WeeklyWindowComesOnlyFromTargetPeriodTest extends TestCase
{
    /** a read of the week of Boundaries: the constant, the method, or the word as a string */
    private const WEEK = '/Boundaries::\s*(?:WEEK\b|week\s*\(|(?:range|window)\s*\(\s*[\'"]week[\'"])/';

    private const THE_ONE_PLACE = 'Modules/AgencyApp/Support/TargetPeriod.php';

    /** @return list<string> the shipped PHP files of the agencies and the targets that read the week of Boundaries, the one place excepted */
    public static function readers(string $root): array
    {
        $found = [];
        foreach (['Modules/AgencyApp', 'Modules/Targets'] as $module) {
            if (! is_dir($root . '/' . $module)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $module, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = ltrim(substr($path, strlen($root)), '/');
                if (! str_ends_with($path, '.php') || preg_match('#/(Tests|Database|vendor|node_modules)/#', $path) === 1 || $rel === self::THE_ONE_PLACE) {
                    continue;
                }
                foreach (preg_split('/\R/', (string) file_get_contents($path)) as $line) {
                    $code = ltrim($line);
                    if (! str_starts_with($code, '*') && ! str_starts_with($code, '//') && ! str_starts_with($code, '/*') && preg_match(self::WEEK, $line) === 1) {
                        $found[] = $rel;
                        break;
                    }
                }
            }
        }
        sort($found);

        return $found;
    }

    public function test_no_file_of_the_agencies_or_the_targets_asks_boundaries_for_the_week_but_target_period(): void
    {
        $this->assertSame(
            [],
            self::readers(dirname(__DIR__, 5)),
            'Ask the week of a target from TargetPeriod::bounds(TargetPeriod::WEEKLY, ...) (or AgencyTargetPeriod::bounds()): it takes the days of a closed window out of the week.'
        );
    }

    public function test_the_scan_sees_what_it_is_there_for(): void
    {
        $root = dirname(__DIR__, 5);
        $this->assertMatchesRegularExpression(self::WEEK, (string) file_get_contents($root . '/' . self::THE_ONE_PLACE), 'the one place reads the week of Boundaries: the pattern finds it');
        foreach (['Boundaries::window(Boundaries::WEEK, $at)', 'Boundaries::range(Boundaries::WEEK)', "Boundaries::window('week', \$at)", 'Boundaries::WEEK'] as $line) {
            $this->assertSame(1, preg_match(self::WEEK, $line), $line);
        }
        foreach (['Boundaries::window(Boundaries::DAY, $at)', 'Boundaries::range(Boundaries::MONTH)', 'Boundaries::today()', 'Boundaries::WEEKDAYS'] as $line) {
            $this->assertSame(0, preg_match(self::WEEK, $line), $line);
        }
    }
}
