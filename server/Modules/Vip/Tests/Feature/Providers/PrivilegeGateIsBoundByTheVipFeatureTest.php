<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Providers;

use Modules\Vip\Services\PrivilegeGate;
use Tests\TestCase;

/**
 * The privilege gate and the level-ladder observer belong to the VIP feature: the base provider names neither, and the gate
 * is still one instance per request (its per-user answers never outlive a request).
 */
final class PrivilegeGateIsBoundByTheVipFeatureTest extends TestCase
{
    public function test_the_gate_is_one_instance_per_request_and_a_new_one_next_request(): void
    {
        $first = app(PrivilegeGate::class);

        $this->assertSame($first, app(PrivilegeGate::class));
        $this->assertSame($first, PrivilegeGate::make());

        $this->app->forgetScopedInstances();

        $this->assertNotSame($first, app(PrivilegeGate::class));
    }

}
