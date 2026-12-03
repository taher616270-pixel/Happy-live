<?php

namespace Modules\Rewards\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Modules\Rewards\Tests\Support\GizmoKind;
use Tests\TestCase;

/**
 * How long a reward lasts is a positive number of days, or nothing (the item's own duration). A negative count is neither: it used to
 * fall into "the item's own duration", and a badge's own duration is for ever.
 */
class RewardsDurationTest extends TestCase
{
    use DatabaseTransactions;

    private GizmoKind $kind;

    protected function setUp(): void
    {
        parent::setUp();
        $fresh = new RewardKinds();
        $this->app->instance(RewardKinds::class, $fresh);
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->app->forgetInstance(Rewards::class);
        $fresh->register($this->kind = new GizmoKind());
    }

    public function test_a_positive_count_a_missing_count_and_zero_are_paid(): void
    {
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['notification_id' => null]);

        foreach ([null, 0, 1, 30, 28974] as $days) {
            $this->assertTrue($rewards->payable('ranking', 'gizmo', 7, $days), var_export($days, true));
            $this->assertTrue($rewards->grant('ranking', $user, 'gizmo', 7, $days, RewardSource::stored('unit'))->isGranted(), var_export($days, true));
        }
        $this->assertSame([null, null, 1, 30, 28974], array_column($this->kind->granted, 2), 'none and zero are the item\'s own duration, the rest is as typed');
    }

    public function test_a_negative_count_is_no_duration_and_reaches_no_kind(): void
    {
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['notification_id' => null]);

        foreach ([-1, -5, PHP_INT_MIN] as $bad) {
            $this->assertFalse($rewards->payable('ranking', 'gizmo', 7, $bad), "payable {$bad}");
            $out = $rewards->grant('ranking', $user, 'gizmo', 7, $bad, RewardSource::stored('unit'));
            $this->assertFalse($out->isGranted(), "granted {$bad}");
            $this->assertSame(SkipReason::NoDuration, $out->reason(), "reason {$bad}");
        }
        $this->assertSame([], $this->kind->granted, 'the kind was never asked: a badge handed the product default would be for ever');
    }
}
