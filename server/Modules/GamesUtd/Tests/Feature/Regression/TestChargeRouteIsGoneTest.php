<?php

namespace Modules\GamesUtd\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** POST /api/testCharge must not exist: a recharge balance is written only by a real purchase. */
class TestChargeRouteIsGoneTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_signed_in_account_cannot_hand_itself_a_recharge_balance(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;
        $before = DB::table('users')->where('id', $user->id)->value('coin_balance');

        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'])
            ->postJson('/api/testCharge', ['amount' => 5_000_000]);

        $this->assertContains(
            $response->status(),
            [404, 405],
            'POST /api/testCharge must not resolve to anything. If this route is ever reintroduced, any signed-in account can hand itself a recharge balance.'
        );
        $this->assertSame($before, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'and the balance did not move');
    }
}
