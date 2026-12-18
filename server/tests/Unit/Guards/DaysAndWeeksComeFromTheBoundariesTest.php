<?php

declare(strict_types=1);

namespace Tests\Unit\Guards;

use PHPUnit\Framework\TestCase;

/**
 * Where a day, a week and a month start is App\Support\Boundaries (00:00 GMT, Sunday, the 1st): the rule is one time for everything, no setting.
 * Two counts, each recorded per file in a baseline that only goes down:
 *
 *  1. a line that works a day, a week or a month out by itself (`startOfWeek()`, `endOfDay()`, `Carbon::today()`, `now()->toDateString()` ...) instead of asking
 *     Boundaries: tests/baselines/days-and-weeks-from-boundaries.json ("pending": the feature has not moved yet, its owner moves it in the same change that
 *     lowers the number; "display": a screen that shows a date to a person and counts nothing);
 *  2. a scheduled task that starts a day, a week or a month (`dailyAt`, `daily`, `weeklyOn`, `monthlyOn`, `monthly`, `quarterly`, `yearly`, `cron` ...) with no
 *     `->atUtcDay()` in its chain: tests/baselines/schedule-utc-day.json ("operational": housekeeping at a fixed hour that stays on the server clock on purpose, "pending").
 *
 * A NEW line, in a new file or an old one, is not in the baseline and fails. A file that has FEWER than recorded fails too, so the number is lowered in the change
 * that moved the lines: it never goes up.
 */
final class DaysAndWeeksComeFromTheBoundariesTest extends TestCase
{
    /** worked out by hand: a day/week/month boundary */
    private const CALC = '/(?:\b(?:startOf|endOf)(?:Week|Day|Month|Year)\s*\(|\b(?:Carbon|CarbonImmutable|Date)::(?:today|yesterday|tomorrow)\s*\(|(?<![:>\w$])(?:today|yesterday|tomorrow)\s*\(\s*\)|(?:\bnow\((?:[^()]|\([^()]*\))*\)|\b(?:Carbon|CarbonImmutable)::now\((?:[^()]|\([^()]*\))*\))(?:\s*->\s*\w+\([^()]*\))*\s*->\s*(?:toDateString\(\s*\)|format\(\s*[\'"](?:Y-m-d|Y-m|Ym|Y|m|n)[\'"]\s*\))|\bdate\(\s*[\'"](?:Y-m-d|Y-m|Ym|Y|y|m|n|F|M)[\'"]|->\s*midnight\s*\(|->\s*setTime\(\s*0\s*,\s*0\b|\bwhereDate\s*\([^;]*?(?:\bnow\(|Carbon(?:Immutable)?::(?:now|today)\()|\b(?:parse|create|strtotime|createFromTimeString|new\s+[^\s(]*Date\w*)\(\s*[\'"](?:today|yesterday|tomorrow|midnight|first day of|last day of|[^\'"]*\b(?:this|last|next) (?:week|month))|->\s*(?:isoWeek|isoWeekYear|weekOfYear|weekOfMonth)\b|->\s*(?:whereMonth|orWhereMonth|whereYear|orWhereYear)\s*\(|(?:\bnow\((?:[^()]|\([^()]*\))*\)|\b(?:Carbon|CarbonImmutable)::now\((?:[^()]|\([^()]*\))*\))(?:\s*->\s*\w+\([^()]*\))*\s*->\s*(?:month|year)\b)/';

    private const SCHEDULE = '/->(twiceDailyAt|twiceDaily|twiceMonthly|quarterlyOn|quarterly|yearlyOn|yearly|lastDayOfMonth|dailyAt|daily|weeklyOn|weekly|monthlyOn|monthly|cron)\(/';

    /** the one place that works them out */
    private const SKIP = ['app/Support/Boundaries.php'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return list<string> the PHP and blade files of the base and of the features that are not tests, migrations or language files */
    private static function files(): array
    {
        $root = self::root();
        $out = [];
        foreach (['app', 'Modules', 'routes'] as $top) {
            if (! is_dir($root . '/' . $top)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $top, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = ltrim(substr($path, strlen($root)), '/');
                if (! str_ends_with($path, '.php') || preg_match('#/(Tests|Database|database|vendor|node_modules|lang|deploy)/#', $path) === 1 || in_array($rel, self::SKIP, true)) {
                    continue;
                }
                $out[] = $rel;
            }
        }
        sort($out);

        return $out;
    }

    private static function isComment(string $line): bool
    {
        $code = ltrim($line);

        return str_starts_with($code, '*') || str_starts_with($code, '//') || str_starts_with($code, '/*') || str_starts_with($code, '#');
    }

    /** @return array<string,int> file => lines that work a day/week/month out by themselves */
    public static function scanCalc(): array
    {
        $found = [];
        foreach (self::files() as $rel) {
            foreach (preg_split('/\R/', (string) file_get_contents(self::root() . '/' . $rel)) as $line) {
                if (! self::isComment($line) && preg_match(self::CALC, $line) === 1) {
                    $found[$rel] = ($found[$rel] ?? 0) + 1;
                }
            }
        }

        return $found;
    }

    /** @return array<string,int> file => scheduled starts of a day or more with no atUtcDay() in their chain */
    public static function scanSchedule(): array
    {
        $found = [];
        foreach (self::files() as $rel) {
            if (preg_match('#^(app/Console/|app/Providers/|Modules/[^/]+/(Providers|Console)/|routes/console\.php$)#', $rel) !== 1) {
                continue;
            }
            $lines = preg_split('/\R/', (string) file_get_contents(self::root() . '/' . $rel));
            foreach ($lines as $i => $line) {
                if (self::isComment($line) || preg_match(self::SCHEDULE, $line) !== 1) {
                    continue;
                }
                $from = $i;
                while ($from > 0 && $i - $from < 8 && ! preg_match('/[;{}]\s*$/', $lines[$from - 1])) {
                    $from--;
                }
                $to = $i;
                while ($to < count($lines) - 1 && $to - $i < 12 && ! str_contains($lines[$to], ';')) {
                    $to++;
                }
                if (! str_contains(implode("\n", array_slice($lines, $from, $to - $from + 1)), 'atUtcDay')) {
                    $found[$rel] = ($found[$rel] ?? 0) + 1;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /** @return array<string,int> */
    private function recorded(string $file, array $kinds): array
    {
        $baseline = json_decode((string) file_get_contents(self::root() . '/tests/baselines/' . $file), true, 512, JSON_THROW_ON_ERROR);
        $all = [];
        foreach ($kinds as $kind) {
            foreach ($baseline[$kind] as $path => $count) {
                $all[$path] = ($all[$path] ?? 0) + $count;
            }
        }
        ksort($all);

        return self::applicable($all, self::root());
    }

    /**
     * A feature's lines are owed only where that feature is on disk: the base on its own has no Modules folder, and a run with some features has only their
     * folders (a leftover empty Modules folder is not a feature either). A module that IS on disk is held to every recorded file, so a file that is gone or
     * changed still fails. Base files (app/, routes/) are always held to the recorded number.
     *
     * @param  array<string,int>  $recorded
     * @return array<string,int>
     */
    private static function applicable(array $recorded, string $root): array
    {
        return array_filter($recorded, static function (string $path) use ($root): bool {
            if (preg_match('#^Modules/([^/]+)/#', $path, $m) !== 1) {
                return true;
            }

            return is_dir($root . '/Modules/' . $m[1]);
        }, ARRAY_FILTER_USE_KEY);
    }

    public function test_every_line_that_works_a_day_or_a_week_out_is_recorded_and_the_numbers_only_go_down(): void
    {
        $this->assertSame(
            $this->recorded('days-and-weeks-from-boundaries.json', ['pending', 'display']),
            self::scanCalc(),
            'A day, a week and a month start where App\Support\Boundaries says (00:00 GMT, Sunday): ask it (range/window/today/startOfDate) instead of startOfWeek()/endOfDay()/Carbon::today()/now()->toDateString(). '
            . 'A feature that moved lowers its file in tests/baselines/days-and-weeks-from-boundaries.json in the same change.'
        );
    }

    public function test_every_scheduled_start_of_a_day_or_more_says_atUtcDay_or_is_recorded(): void
    {
        $this->assertSame(
            $this->recorded('schedule-utc-day.json', ['operational', 'pending']),
            self::scanSchedule(),
            'A task that starts a day, a week or a month calls ->atUtcDay() (00:00 GMT whatever APP_TIMEZONE says), or is recorded in tests/baselines/schedule-utc-day.json as operational with the reason.'
        );
    }

    public function test_the_scans_see_what_they_are_there_for(): void
    {
        $this->assertNotSame([], self::scanCalc(), 'the scan found nothing: it is not looking at the code any more');
        // every form that works a day, a week or a month out by itself is caught
        foreach ([
            '$a = now()->startOfWeek();', '$a = $x->copy()->endOfDay();', '$a = Carbon::now()->startOfMonth();', '$a = $d->startOfYear();',
            '$d = Carbon::today();', '$d = CarbonImmutable::today();', '$d = Carbon::yesterday();', '$d = Date::tomorrow();',
            '$d = today();', '$d = yesterday()->toDateString();', 'return today ( );',
            '$d = now()->toDateString();', '$d = Carbon::now()->toDateString();', '$d = now()->subDay()->toDateString();', '$d = now()->subDays(7)->addHour()->toDateString();',
            "\$d = now()->format('Y-m-d');", '$d = Carbon::now()->subDay()->format("Y-m-d");', "\$d = CarbonImmutable::now()->format( 'Y-m-d' );",
            "\$d = date('Y-m-d');", "\$d = date('Y-m-d', time());", "\$d = date('Y-m-d', strtotime('-1 day'));",
            '$d = now("UTC")->toDateString();', '$d = Carbon::now(\'UTC\')->subDay()->format(\'Y-m-d\');', '$d = now(config("app.timezone"))->toDateString();',
            '$a = $x->midnight();', '$a = now()->midnight();', '$a = $x->copy()->setTime(0, 0);', '$a = $x->setTime(0,0,0);',
            "\$q->whereDate('created_at', now());", "\$q->whereDate('created_at', '>=', Carbon::now()->subDay());", "\$q->whereDate('created_at', Carbon::today());",
            "\$a = Carbon::parse('today');", '$a = Carbon::parse("yesterday");', "\$a = strtotime('midnight');", "\$a = Carbon::parse('monday this week');", "\$a = Carbon::parse('first day of next month');", "\$a = new DateTime('last day of this month');",
            '$w = $x->isoWeek;', '$w = $x->isoWeek();', '$w = now()->weekOfYear;', '$w = $x->weekOfMonth();', '$w = $x->isoWeekYear;',
            "\$m = date('m');", "\$y = date('Y');", "\$k = date('Y-m');", "\$q->whereMonth('created_at', 12);", "\$q->whereYear('created_at', \$y);", '$m = now()->month;', '$y = Carbon::now()->year;', '$m = now()->subMonth()->month;',
            "\$m = now()->format('m');", "\$k = Carbon::now()->format('Y-m');",
        ] as $line) {
            $this->assertSame(1, preg_match(self::CALC, $line), $line);
        }
        // and what is not one is left alone
        foreach ([
            '$d = Boundaries::today();', '$d = Boundaries::today($at);', '$d = $this->today();', '$d = self::today($x);', '$d = $today;',
            "\$d = now()->format('Y-m-d H:i:s');", '$d = now()->timestamp;', '$d = $row->start_date->toDateString();', '$d = Carbon::parse($x)->toDateString();',
            "\$d = date('H:i');", '$d = Boundaries::startOfDate($x);',
            "\$q->whereDate('created_at', \$day);", "\$q->whereDate('created_at', '2026-12-02');", '$a = $x->setTime(9, 30);', '$a = $x->setTime(12, 0);', '$a = $x->midnightly();',
            "\$a = Carbon::parse('2026-12-02');", "\$a = Carbon::parse(\$row->start_date);", '$a = $x->diffForHumans();', '$w = $x->dayOfWeek;', '$w = $request->query("weekOfYear");',
            "\$m = date('H:i');", '$m = $row->month;', '$m = $request->month;', "\$q->where('month', 12);", '$m = Boundaries::range("month");',
        ] as $line) {
            $this->assertSame(0, preg_match(self::CALC, $line), $line);
        }
        foreach (['dailyAt', 'daily', 'weeklyOn', 'monthlyOn', 'twiceDaily', 'twiceDailyAt', 'quarterly', 'yearly', 'lastDayOfMonth', 'cron'] as $method) {
            $this->assertSame(1, preg_match(self::SCHEDULE, "->{$method}('1')"), $method);
        }
    }

    public function test_a_feature_is_held_to_its_recorded_files_only_where_it_is_on_disk_and_the_base_always(): void
    {
        $tmp = sys_get_temp_dir() . '/bounds-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        $recorded = ['Modules/Gifts/A.php' => 2, 'Modules/Wallet/B.php' => 3, 'app/Console/Kernel.php' => 6];
        try {
            $this->assertSame(['app/Console/Kernel.php' => 6], self::applicable($recorded, $tmp), 'the base on its own: no Modules folder, so no feature file to count');
            mkdir($tmp . '/Modules');
            $this->assertSame(['app/Console/Kernel.php' => 6], self::applicable($recorded, $tmp), 'an empty Modules folder (left by a test or a run) has no feature either: the base is still held');
            mkdir($tmp . '/Modules/Gifts');
            $this->assertSame(['Modules/Gifts/A.php' => 2, 'app/Console/Kernel.php' => 6], self::applicable($recorded, $tmp), 'Gifts is on disk: every recorded Gifts file is owed, a gone one still fails; Wallet is not on disk');
        } finally {
            foreach (['/Modules/Gifts', '/Modules'] as $d) {
                if (is_dir($tmp . $d)) {
                    rmdir($tmp . $d);
                }
            }
            rmdir($tmp);
        }
    }
}
