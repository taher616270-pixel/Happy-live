<?php

namespace Modules\PaymentGateways\Tests\Feature\Withdrawal;

use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The engine asks whether agencies.pending_coins exists before it counts the held coins. A "no" must not be remembered: a queue worker or an Octane
 * process that booted before the migration would otherwise keep spending the held coins until it is restarted. A "yes" is remembered (the column is
 * never dropped), so the schema is not asked on every move after that.
 */
final class PendingCoinsColumnCheckTest extends TestCase
{
    private function seen(?bool $set = null): bool
    {
        $property = new ReflectionProperty(ShippingAgencyCoinsEngine::class, 'pendingCoinsColumnSeen');
        if ($set !== null) {
            $property->setValue(null, $set);
        }

        return (bool) $property->getValue();
    }

    private function ask(): bool
    {
        return (new ReflectionMethod(ShippingAgencyCoinsEngine::class, 'hasPendingCoinsColumn'))->invoke(null);
    }

    protected function tearDown(): void
    {
        $this->seen(false);
        parent::tearDown();
    }

    public function test_a_missing_column_is_asked_again_every_time_and_a_found_one_is_remembered(): void
    {
        $this->seen(false);
        Schema::shouldReceive('hasColumn')->with('agencies', 'pending_coins')->times(3)->andReturn(false, false, true);

        $this->assertFalse($this->ask(), 'the migration has not run yet');
        $this->assertFalse($this->ask(), 'still not: asked again, not remembered as "no"');
        $this->assertTrue($this->ask(), 'the migration ran in the meantime: the very next move counts the held coins');
        $this->assertTrue($this->ask(), 'remembered: the schema is not asked a fourth time');
        $this->assertTrue($this->seen());
    }
}
