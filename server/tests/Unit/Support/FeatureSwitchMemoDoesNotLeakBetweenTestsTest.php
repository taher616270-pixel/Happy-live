<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\FeatureSwitch;
use Tests\TestCase;

/**
 * FeatureSwitch keeps an answer for two seconds in a static variable, which lives as long as the process: a test that read a switch left its answer for the
 * next test method (a different database state, the same answer). Tests\TestCase::setUp() empties it. The two methods run in this order: the first leaves a stale
 * answer behind, the second must not see it.
 */
final class FeatureSwitchMemoDoesNotLeakBetweenTestsTest extends TestCase
{
    private static function memo(): array
    {
        return (new \ReflectionProperty(FeatureSwitch::class, 'memo'))->getValue();
    }

    public function test_a_first_test_leaves_a_stale_answer_in_the_memo(): void
    {
        (new \ReflectionProperty(FeatureSwitch::class, 'memo'))->setValue(null, ['zz_leak' => [time(), true]]);

        $this->assertArrayHasKey('zz_leak', self::memo(), 'the stale answer is there while this test runs');
    }

    public function test_the_next_test_starts_with_an_empty_memo(): void
    {
        $this->assertArrayNotHasKey('zz_leak', self::memo(), 'the answer of the test before is not carried into this one');
    }
}
