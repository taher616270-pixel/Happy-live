<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * The week is fixed Sunday to Saturday (#1314) and the migration that retires the two week settings deletes their rows. A feature that still reads
 * them (or plants them in a seeder) would get null the day after: Ranking would fall to Monday, the weekly-ranking schedule would move a day.
 *
 * RED ON PURPOSE until every feature that names the two keys is changed by its owner (Ranking, RankingReward, AgencyApp and the comments in Targets).
 * The migration must not run before this is green.
 */
class NoFeatureReadsTheRetiredWeekSettingsTest extends TestCase
{
    public function test_no_code_of_any_feature_names_the_two_retired_week_settings(): void
    {
        $root = str_replace(chr(92), '/', base_path('Modules'));
        $hits = [];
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

        $this->assertSame([], $hits, 'these features still name week_start / week_end: the week is fixed, the rows are deleted by the migration');
    }
}
