<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Tests\TestCase;

/** The level reward form tells the panel it is a reward screen (slot reward.screen), under the permission name its controller uses. */
final class LevelRewardFormIsARewardScreenTest extends TestCase
{
    public function test_the_level_reward_screen_is_registered_by_the_levels_under_its_permission_name(): void
    {
        $controller = new \ReflectionClass(\Modules\Levels\Admin\Controllers\RewardLevelIntervalController::class);
        $permission = $controller->getProperty('permission_name')->getDefaultValue();

        $this->assertSame('reward-level-interval', $permission);
        $this->assertArrayHasKey($permission, PanelSlots::all('reward.screen'));
        $this->assertSame([], PanelSlots::get('reward.screen', $permission));
    }
}
