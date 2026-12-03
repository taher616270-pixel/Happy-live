<?php

namespace Modules\Mall\Tests\Feature\Packs;

use App\Support\FeatureCalls;
use Modules\Mall\Models\PackageReward;
use Tests\TestCase;

/**
 * Owner decision 2026-11: a medal is never a prize. A package-reward row that still carries an old medal type is left as it is
 * (ignored, never deleted or rewritten) and the model no longer asks the medals feature anything.
 */
class PackageRewardKnowsNoMedalTest extends TestCase
{
    private array $savedCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $p = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->savedCalls = $p->getValue();
        FeatureCalls::register('medals.is_medal_type', 'mall', fn ($type) => $type === 'medal_old');
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        parent::tearDown();
    }

    private function fire(string $event, PackageReward $row): void
    {
        PackageReward::getEventDispatcher()->until("eloquent.{$event}: " . PackageReward::class, $row);
    }

    public function test_an_old_medal_row_keeps_its_target_on_create_and_update(): void
    {
        $this->app['request']->merge(['target4' => 999]);
        foreach (['creating', 'updating'] as $event) {
            $row = new PackageReward(['target_type' => 'medal_old', 'target' => 7]);
            $this->fire($event, $row);
            $this->assertSame(7, $row->target, "{$event} must not take the medal target from the request");
        }
    }

    public function test_the_model_source_does_not_ask_the_medals_feature(): void
    {
        $this->assertStringNotContainsString('medals.', file_get_contents((new \ReflectionClass(PackageReward::class))->getFileName()));
    }
}
