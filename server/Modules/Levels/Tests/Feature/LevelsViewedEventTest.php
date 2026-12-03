<?php

namespace Modules\Levels\Tests\Feature;

use Modules\Levels\Services\LevelUp;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The level screens of the base say user.levels_viewed; the levels feature corrects the user's stale ladder when it hears it. */
final class LevelsViewedEventTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    public function test_the_event_reaches_the_level_recalculation_with_the_user(): void
    {
        $seen = [];
        $this->app->instance(LevelUp::class, \Mockery::mock(LevelUp::class, function ($m) use (&$seen) {
            $m->shouldReceive('recalculateOnView')->once()->andReturnUsing(function ($user) use (&$seen) { $seen[] = $user->id; });
        }));
        $user = User::factory()->create();

        event('user.levels_viewed', [$user]);

        $this->assertSame([$user->id], $seen);
    }

    public function test_the_levels_controller_says_the_event_and_names_no_level_class(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Levels/Http/Controllers/Api/UserLevelsController.php'));

        $this->assertStringContainsString("event('user.levels_viewed'", $source);
        $this->assertStringNotContainsString('LevelUp', $source);
    }
}
