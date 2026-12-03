<?php

declare(strict_types=1);

namespace Modules\Events\Tests\Feature\Rbac;

use Tests\Feature\Rbac\HandleActionListsGoldenTest;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Tests\TestCase;

/**
 * wave5 W5-1 (EVENTS): the panel's shared executors may run the events feature's actions and generic deletes only because
 * the feature's own providers register them in HandleActionRegistry. The base list no longer names them. Values are pinned
 * to the ones the base used to hold (HandleActionListsGoldenTest pins the assembled whole).
 */
final class EventsHandleActionRegistrationTest extends TestCase
{
    private const ACTIONS = [
        'Modules\Events\Http\Actions\EventReportAction' => ['models' => null, 'permissions' => ['return-switch-event_report']],
    ];

    /** class => slug the feature registered it under */
    private const OWNERS = [
        'Modules\Achievement\Entities\Achievement' => 'achievement',
        'Modules\Events\Entities\WeeklyStar' => 'events',
        'Modules\RoomBoom\Entities\SuperBoomRule' => 'events',
        'Modules\DailyPrize\Entities\DailyGift' => 'daily_prize',
        'Modules\RankingReward\Entities\WinnerRanking' => 'ranking_rewards',
        'Modules\Tasks\Entities\DailyTask' => 'daily_tasks',
        'Modules\Tasks\Entities\TaskReward' => 'daily_tasks',
    ];

    /** the entries other features registered under the events' slug exist only where that feature's module is installed */
    private function installedOwners(): array
    {
        return array_filter(self::OWNERS, fn (string $slug, string $class): bool => \Nwidart\Modules\Facades\Module::isEnabled(explode('\\', $class)[1]), ARRAY_FILTER_USE_BOTH);
    }

    public function test_the_providers_register_the_events_entries_with_the_values_the_base_used_to_hold(): void
    {
        foreach (self::ACTIONS as $class => $rule) {
            $this->assertSame($rule, HandleActionPolicy::actions()[$class] ?? null, $class);
            $this->assertSame('events', HandleActionRegistry::listedBy('actions', $class), $class);
        }
        foreach ($this->installedOwners() as $class => $slug) {
            $this->assertArrayHasKey($class, HandleActionPolicy::deletePermissions(), $class);
            $this->assertSame($slug, HandleActionRegistry::listedBy('deletePermissions', $class), $class);
        }
        $this->assertSame('event_report', HandleActionPolicy::deletePermissions()['Modules\Events\Entities\WinnerReward']);
        $this->assertSame(
            ['weekly-star', 'weekly-cp'],
            array_keys(HandleActionPolicy::deletePermissions()['Modules\Events\Entities\WeeklyStar'])
        );
    }

    public function test_the_base_lists_no_longer_name_them(): void
    {
        foreach (array_keys(self::ACTIONS) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::ACTIONS, $class);
        }
        foreach (array_keys(self::OWNERS) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::DELETE_PERMISSIONS, $class);
        }
    }

    public function test_without_the_feature_the_entries_are_not_in_the_assembled_lists(): void
    {
        HandleActionRegistry::flush();

        foreach (array_keys(self::ACTIONS) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::actions(), $class);
        }
        foreach (array_keys(self::OWNERS) as $class) {
            $this->assertArrayNotHasKey($class, HandleActionPolicy::deletePermissions(), $class);
        }
    }
}
