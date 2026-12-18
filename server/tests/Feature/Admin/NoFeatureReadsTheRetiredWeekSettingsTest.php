<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * The week is fixed Sunday to Saturday and the migration that retires the two week settings deletes their rows. A feature that still reads
 * them (or plants them in a seeder) would get null the day after: Ranking would fall to Monday, the weekly-ranking schedule would move a day.
 *
 * The scan runs over every module of the tree (none on the base alone) and is proven on a fixture module of the test's own, so a broken scan cannot
 * pass by finding nothing.
 */
class NoFeatureReadsTheRetiredWeekSettingsTest extends TestCase
{
    /** @return list<string> the files under $root (outside Tests/ and Database/Migrations/) that name week_start or week_end */
    private function namesOfTheRetiredKeys(string $root): array
    {
        $root = str_replace(chr(92), '/', $root);
        $hits = [];
        if (! is_dir($root)) {
            return [];
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(chr(92), '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || str_contains($path, '/Tests/') || str_contains($path, '/Database/Migrations/')) {
                continue;
            }
            if (preg_match('/week_start|week_end/', (string) file_get_contents($path))) {
                $hits[] = substr($path, strlen($root) + 1);
            }
        }
        sort($hits);

        return $hits;
    }

    public function test_the_scan_finds_a_feature_that_names_a_retired_key_and_skips_its_tests_and_migrations(): void
    {
        $root = sys_get_temp_dir() . '/week-keys-' . bin2hex(random_bytes(4));
        $files = [
            'Reader/Services/Week.php' => "<?php return settings()->get('week_start');",
            'Reader/Seeders/Plant.php' => "<?php settings()->set('week_end', 6);",
            'Reader/Tests/WeekTest.php' => "<?php // week_start in a test is not a reader",
            'Reader/Database/Migrations/2026_01_01_000000_drop.php' => "<?php // deletes week_start",
            'Clean/Services/Day.php' => "<?php return 'sunday';",
        ];
        try {
            foreach ($files as $rel => $body) {
                @mkdir(dirname($root . '/' . $rel), 0777, true);
                file_put_contents($root . '/' . $rel, $body);
            }

            $this->assertSame(['Reader/Seeders/Plant.php', 'Reader/Services/Week.php'], $this->namesOfTheRetiredKeys($root));
        } finally {
            foreach (array_keys($files) as $rel) {
                @unlink($root . '/' . $rel);
            }
        }
    }

    public function test_no_code_of_any_feature_names_the_two_retired_week_settings(): void
    {
        $this->assertSame([], $this->namesOfTheRetiredKeys(base_path('Modules')), 'these features still name week_start / week_end: the week is fixed, the rows are deleted by the migration');
    }
}
