<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Providers;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Games\Support\UnlockConditions;
use Tests\TestCase;

/** The games open for a user with any VIP: the VIP registers that condition itself (the games read no VIP table), with no threshold. */
final class VipRegistersItsGamesUnlockConditionTest extends TestCase
{
    use DatabaseTransactions;

    private function condition(): array
    {
        $all = UnlockConditions::all();
        $this->assertArrayHasKey('vip', $all, 'the VIP did not register its games condition');

        return $all['vip'];
    }

    public function test_a_user_with_a_vip_meets_it_and_one_without_does_not(): void
    {
        $condition = $this->condition();
        $this->assertNull($condition['threshold'], 'the condition has no number');
        $with = User::factory()->create();
        $without = User::factory()->create();
        DB::table('users_vips')->insert([
            'user_id' => $with->id, 'vip_id' => 1, 'level' => 1, 'is_used' => 0, 'expire' => time() - 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertTrue(($condition['check'])((int) $with->id, null), 'an ended VIP still counts');
        $this->assertFalse(($condition['check'])((int) $without->id, null));
    }

    public function test_a_deleted_vip_does_not_count(): void
    {
        $user = User::factory()->create();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => 1, 'level' => 1, 'is_used' => 1, 'expire' => time() + 1000, 'deleted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertFalse(($this->condition()['check'])((int) $user->id, null));
    }
}
