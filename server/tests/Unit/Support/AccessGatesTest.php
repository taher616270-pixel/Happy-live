<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\AccessGates;
use Tests\TestCase;

/** The registry is process-wide and the real gates (registered by features) must survive these tests, so every test uses a context of its own. */
final class AccessGatesTest extends TestCase
{
    public function test_any_one_gate_that_denies_denies(): void
    {
        AccessGates::register('a', 'probe.any', fn (int $x, int $y): bool => false);
        AccessGates::register('b', 'probe.any', fn (int $x, int $y): bool => $y === 2);

        $this->assertTrue(AccessGates::denies('probe.any', 1, 2));
        $this->assertFalse(AccessGates::denies('probe.any', 1, 3));
    }

}
