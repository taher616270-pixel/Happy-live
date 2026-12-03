<?php

namespace Modules\DailyPrize\Tests\Feature;

use Tests\TestCase;

/** owner rule 2026-10-10: no `+=` + save() on a counter column; the day's points are one atomic increment */
final class TaskCollectPointsIsAnAtomicIncrementTest extends TestCase
{
    public function test_the_day_points_are_not_written_with_plus_equals(): void
    {
        $this->assertStringNotContainsString('points +=', (string) file_get_contents(base_path('Modules/Tasks/Services/TaskService.php')));
    }
}
