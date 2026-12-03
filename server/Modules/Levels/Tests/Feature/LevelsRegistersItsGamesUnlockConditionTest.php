<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Games\Support\UnlockConditions;
use Tests\TestCase;

/** The games open for a user who reached a wealth level: the levels register that condition themselves (the games read no level table), with the games' own number `games_min_level`. */
final class LevelsRegistersItsGamesUnlockConditionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! class_exists(UnlockConditions::class)) {
            $this->markTestSkipped('the games are not installed in this tree');
        }
    }

    private function condition(): array
    {
        $all = UnlockConditions::all();
        $this->assertArrayHasKey('level', $all, 'the levels did not register their games condition');

        return $all['level'];
    }

    public function test_it_keeps_the_games_own_number_and_its_default(): void
    {
        $threshold = $this->condition()['threshold'];

        $this->assertSame('games_min_level', $threshold['config']);
        $this->assertSame(10, $threshold['default']);
        $this->assertSame(0, $threshold['min']);
    }

    public function test_a_user_at_or_above_the_number_meets_it_and_one_below_does_not(): void
    {
        $check = $this->condition()['check'];
        $high = User::factory()->create(['sender_level' => 12]);
        $exact = User::factory()->create(['sender_level' => 10]);
        $low = User::factory()->create(['sender_level' => 9]);

        $this->assertTrue($check((int) $high->id, 10));
        $this->assertTrue($check((int) $exact->id, 10));
        $this->assertFalse($check((int) $low->id, 10));
    }

    public function test_zero_closes_the_condition(): void
    {
        $check = $this->condition()['check'];
        $user = User::factory()->create(['sender_level' => 50]);

        $this->assertFalse($check((int) $user->id, 0));
        $this->assertFalse($check((int) $user->id, null));
    }
}
