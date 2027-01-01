<?php

namespace Modules\Vip\Tests\Feature\Center;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Ban;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Round 2 (Adam's review of round 1): the gift lookup counts on a counter of its own, and answers a banned account as nobody.
 */
final class VipCenterRound2Test extends RegressionTestCase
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

    public function test_recipient_throttle_counter_is_not_shared_with_other_routes(): void
    {
        Sanctum::actingAs($this->u());
        for ($i = 0; $i < 12; $i++) {
            $this->postJson('/api/community/notifications/read_all');
        }
        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->getJson('/api/vips/recipient?number=999999999')->status();
        }
        $this->assertNotContains(429, $codes, 'only 12 lookups after 12 other calls: ' . json_encode($codes));
    }

    public function test_recipient_banned_answers_as_nobody(): void
    {
        $b = $this->u();
        Ban::query()->create(['user_id' => $b->id, 'uid' => $b->uid, 'user_type' => 0, 'duration' => 10000, 'type' => 'normal', 'description_en' => 'x', 'description_ar' => 'x']);
        Cache::flush();
        $this->assertTrue(app(\App\Services\BanGuard::class)->accountBanned($b), 'precondition: the account is banned');
        Sanctum::actingAs($this->u());
        $nobody = $this->getJson('/api/vips/recipient?number=999999999')->assertStatus(404)->json();
        $this->assertSame($nobody, $this->getJson('/api/vips/recipient?number=' . $b->id)->assertStatus(404)->json(), 'a banned account answers as nobody');
    }
}
