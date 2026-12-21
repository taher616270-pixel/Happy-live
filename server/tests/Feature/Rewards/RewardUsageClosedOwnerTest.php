<?php

declare(strict_types=1);

namespace Tests\Feature\Rewards;

use App\Rewards\RewardUsage;
use App\Services\AppFeatureService;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A feature the admin switched off keeps its provider booted, so its reporter stays registered. Its rewards pay nothing now and pay again when the feature
 * opens, so (owner, 2026-11-04) the item they name is NOT deletable: usedBy() answers every owner and the delete guards ask it. A screen that lists what is
 * paid now asks usedByOpenOwners(), which skips the closed ones.
 */
final class RewardUsageClosedOwnerTest extends RegressionTestCase
{
    protected function tearDown(): void
    {
        FeatureSwitch::useManifests(null);
        parent::tearDown();
    }

    /** a feature that is on and one that is switched off in app_features, each with a reporter that names item 7 */
    private function twoOwners(RewardUsage $usage): void
    {
        FeatureSwitch::useManifests(fn () => [
            'ru_open' => ['slug' => 'ru_open', 'module' => 'RuOpen', 'app_switch' => 'ru_open'],
            'ru_closed' => ['slug' => 'ru_closed', 'module' => 'RuClosed', 'app_switch' => 'ru_closed'],
        ]);
        DB::table('app_features')->updateOrInsert(['slug' => 'ru_closed'], ['name' => 'ru_closed', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_features')->updateOrInsert(['slug' => 'ru_open'], ['name' => 'ru_open', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        AppFeatureService::forgetStatus('ru_closed');
        AppFeatureService::forgetStatus('ru_open');

        $usage->register('ru_closed', fn (string $kind, array $targets): array => [['target' => 7, 'reward' => 'closed prize', 'url' => null]]);
        $usage->register('ru_open', fn (string $kind, array $targets): array => [['target' => 7, 'reward' => 'open prize', 'url' => null]]);
        $usage->register('not_a_feature', fn (string $kind, array $targets): array => [['target' => 7, 'reward' => 'base prize', 'url' => null]]);
    }

    public function test_used_by_answers_every_owner_closed_or_open(): void
    {
        $usage = new RewardUsage();
        $this->twoOwners($usage);

        $this->assertSame(['not_a_feature', 'ru_closed', 'ru_open'], collect($usage->usedBy('special_id', [7]))->pluck('feature')->sort()->values()->all());
    }

    public function test_used_by_open_owners_skips_a_feature_that_is_switched_off(): void
    {
        $usage = new RewardUsage();
        $this->twoOwners($usage);

        $rows = $usage->usedByOpenOwners('special_id', [7]);

        $this->assertSame(['not_a_feature', 'ru_open'], collect($rows)->pluck('feature')->sort()->values()->all());
        $this->assertNotContains('ru_closed', array_column($rows, 'feature'));
        $this->assertSame([], $usage->usedByOpenOwners('special_id', []));
    }
}
