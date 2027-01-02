<?php

namespace Modules\Family\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

/**
 * The weekly family ranking is the week that starts on Sunday and ends on Saturday, whatever the process-wide Carbon
 * week setting says.
 */
class FamilyWeekStartsOnSundayTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_weekly_ranking_runs_from_sunday_to_saturday_even_when_carbon_week_starts_on_monday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-21 12:00:00')); // a Wednesday

        $seen = null;
        $repo = \Mockery::mock(\Modules\Family\Repositories\FamilyRankRepository::class);
        $repo->shouldReceive('ranking')->once()->andReturnUsing(function (...$args) use (&$seen) {
            $seen = $args[1] ?? null;

            return new LengthAwarePaginator([], 0, 10);
        });
        $service = new \Modules\Family\Services\FamilyService(
            app(\Modules\Family\Repositories\FamilyRepository::class),
            app(\Modules\Family\Repositories\FamilyUserRepository::class),
            app(\App\Domain\Repositories\UserRepository::class),
            $repo,
        );

        $service->ranking('week');

        $this->assertSame('2026-10-18', $seen['created_at'][0]->toDateString(), 'the week starts on Sunday');
        $this->assertSame('2026-10-24', $seen['created_at'][1]->toDateString(), 'the week ends on Saturday');
    }
}
