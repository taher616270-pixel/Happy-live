<?php

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Round 3 (Adam): the gift lookup's counter is one per user, not one for everybody: a user who spent his 20 lookups does not shut the next user out.
 */
final class VipCenterRound3Test extends RegressionTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function u(): User
    {
        return $this->makeUser(['phone' => '+2010' . random_int(10000000, 99999999), 'coin_balance' => 5000]);
    }

    public function test_one_users_twenty_lookups_do_not_shut_the_next_user_out(): void
    {
        Sanctum::actingAs($this->u());
        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/vips/recipient?number=999999999')->assertStatus(404);
        }
        $this->getJson('/api/vips/recipient?number=999999999')->assertStatus(429);

        Sanctum::actingAs($this->u());
        $this->getJson('/api/vips/recipient?number=999999999')->assertStatus(404);
    }
}
