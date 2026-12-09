<?php

namespace Modules\AgencyApp\Tests\Feature\Events;

use Modules\Events\Tests\Feature\EventsQaTestCase;

use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * The charge tier claim (api/charge-events/received-rewards): a user who reached a tier is paid its prize once; a double claim, and a
 * total below the tier are refused (an agency owner takes part like anybody, 11-20). There is no ranking of the top chargers any more (owner, 2026-11-13): every user stands alone.
 */
class ChargeKingApiTest extends EventsQaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    // ------------------------------------------------- received_rewards (targets)

    private function seedTarget(int $value, int $coins = 200): int
    {
        $targetId = DB::table('charge_events')->insertGetId([
            'tile' => 'QA-T', 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('reward_charges')->insert([
            'charge_event_id' => $targetId, 'type' => 'coins', 'target' => (string) $coins,
            'expire' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $targetId;
    }

    public function test_received_rewards_pays_once_then_rejects_double_claim(): void
    {
        $u = $this->makeUser(['coin_balance' => 0]);
        $this->insertCharge($u->id, 1000, Carbon::now()->startOfMonth()->addDay());
        $targetId = $this->seedTarget(500, 200);

        Sanctum::actingAs($u);

        $first = $this->postJson('api/charge-events/received-rewards', ['target_id' => $targetId]);
        $first->assertStatus(200);
        $this->assertTrue((bool) $first->json('success'), 'first claim succeeds: ' . $first->getContent());
        $this->assertSame((float) 200, $this->coinBalance($u->id));

        $second = $this->postJson('api/charge-events/received-rewards', ['target_id' => $targetId]);
        $this->assertFalse((bool) $second->json('success'), 'second claim must be rejected');
        $this->assertSame((float) 200, $this->coinBalance($u->id), 'no double payout');
        $this->assertSame(1, DB::table('user_charge_events')->where('user_id', $u->id)->where('charge_event_id', $targetId)->count());
        $this->assertSame(1, $this->coinLogCount($u->id, 'charge_event'));
    }

    public function test_received_rewards_pays_a_charge_agency_owner_like_anybody_and_rejects_below_target(): void
    {
        $targetId = $this->seedTarget(500);

        // The owner of a charge agency (agencies.type 2, the coin resellers): the event is for people, agency owners take part (charge_king 1.5.3, 11-20),
        // so he is paid the tier he reached, once.
        $staff = $this->makeUser(['coin_balance' => 0]);
        DB::table('agencies')->insert(['name' => 'QA charge agency', 'type' => 2, 'app_owner_id' => $staff->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->insertCharge($staff->id, 5000, Carbon::now()->startOfMonth()->addDay());
        Sanctum::actingAs($staff);
        $res = $this->postJson('api/charge-events/received-rewards', ['target_id' => $targetId]);
        $this->assertTrue((bool) $res->json('success'), 'a charge agency owner takes part: ' . $res->getContent());
        $this->assertSame((float) 200, $this->coinBalance($staff->id));
        $this->assertFalse((bool) $this->postJson('api/charge-events/received-rewards', ['target_id' => $targetId])->json('success'), 'and once');
        $this->assertSame((float) 200, $this->coinBalance($staff->id), 'no double payout');

        // Below target.
        $poor = $this->makeUser(['coin_balance' => 0]);
        $this->insertCharge($poor->id, 100, Carbon::now()->startOfMonth()->addDay());
        Sanctum::actingAs($poor);
        $res2 = $this->postJson('api/charge-events/received-rewards', ['target_id' => $targetId]);
        $this->assertFalse((bool) $res2->json('success'), 'below-target must be rejected');
        $this->assertSame(0.0, $this->coinBalance($poor->id));

        // Unknown target id.
        $res3 = $this->postJson('api/charge-events/received-rewards', ['target_id' => 99999999]);
        $this->assertFalse((bool) $res3->json('success'), 'unknown target must be rejected');
    }
}