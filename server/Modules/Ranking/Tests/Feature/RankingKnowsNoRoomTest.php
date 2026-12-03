<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Tests\TestCase;

/**
 * The ranking knows no room (owner 2026-11-06): no room board, no one-room board, no room section of the scores, no room star on the
 * home strip. A feature that names the rooms cannot be installed without them; the rooms name themselves when they are opened.
 */
final class RankingKnowsNoRoomTest extends TestCase
{
    public function test_no_file_of_the_ranking_names_a_room(): void
    {
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Ranking'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! preg_match('/\.(php|json|md)$/', $path) || preg_match('#/(Tests|Database)/|/CHANGELOG\.md$|/signature\.json$#', $path)) {
                continue;
            }
            if (preg_match_all('/room|salons?|raum|räume|комнат|房间|룸|रूम|রুম|اتاق|غرف|روم|\bodalar?\b|odan|\bpk\b|\bmic\b/iu', (string) file_get_contents($path), $m)) {
                $hits[] = substr($path, strlen(str_replace('\\', '/', base_path())) + 1) . ' : ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $hits, "words of the rooms in the ranking's files:\n" . implode("\n", $hits));
    }

    public function test_the_room_class_and_the_two_room_urls_are_gone(): void
    {
        $this->assertFileDoesNotExist(base_path('Modules/Ranking/Services/RoomRanking.php'));
        $this->assertFileDoesNotExist(base_path('Modules/Ranking/Tests/Feature/RoomRankingTest.php'));

        $routes = (string) file_get_contents(base_path('Modules/Ranking/Routes/api.php'));
        $this->assertStringNotContainsString("'/room'", $routes);
        $this->assertStringNotContainsString("'/one-room'", $routes);
        $this->assertStringContainsString("Route::post('/', ", $routes);
        $this->assertStringContainsString("'/top_user_ranking'", $routes);
    }

    public function test_the_scores_have_no_room_section(): void
    {
        $this->assertNotContains('room', \Modules\Ranking\Services\RankingScoreService::SECTIONS);
        $this->assertNotContains('room', \Modules\Ranking\Services\RankingService::CLASS_TO_SECTION);
    }
}
