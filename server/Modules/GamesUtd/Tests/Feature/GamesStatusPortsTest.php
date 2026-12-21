<?php

namespace Modules\GamesUtd\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** The games rank has its own backfill command, which hands the period to the ranking. */
final class GamesStatusPortsTest extends TestCase
{
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    #[\PHPUnit\Framework\Attributes\Group('needs:Ranking')]
    public function test_the_ranking_backfill_command_hands_the_games_section_to_the_ranking_service(): void
    {
        $this->requireFeatures('Ranking');
        $service = \Mockery::mock(\Modules\Ranking\Services\GameRankingService::class);
        $service->shouldReceive('backfillFromDB')->once()->with('weekly')->andReturn(5);
        $this->app->instance(\Modules\Ranking\Services\GameRankingService::class, $service);

        // ranking:backfill rebuilds every section and needs a Redis; this command hands the period to
        // GameRankingService and needs none.
        Artisan::call('game:backfill-ranking', ['--type' => 'weekly']);
        $this->assertStringContainsString('→ 5 users loaded into Redis', Artisan::output());
    }
}
