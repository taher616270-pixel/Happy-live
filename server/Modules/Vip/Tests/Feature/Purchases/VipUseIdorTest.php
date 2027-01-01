<?php

namespace Modules\Vip\Tests\Feature\Purchases;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #284 HIGH — POST /api/vips/use (VipController::vip_use ->
 * VipService::userVip()) looked the target row up with UserVipRepository::
 * findByIdWithOVip($id), which read `find($id)` with no ownership scope at
 * all. Any authenticated user could pass another user's vip_id and either
 * deactivate their active VIP (VipCommon::deactivateVip() takes no owner
 * parameter of its own - the row it is handed is the only gate) or force an
 * activation side-effect chain on a VIP that was never theirs to use.
 *
 * findByIdWithOVip() is now scoped to `user_id = $request->user()->id`, so a
 * vip_id that exists but belongs to someone else reads back null - the same
 * 404 an id that does not exist at all gets.
 */
class VipUseIdorTest extends RegressionTestCase
{
    private User $attacker;
    private User $victim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        $this->attacker = $this->makeUser(['type_user' => 0]);
        $this->victim   = $this->makeUser(['type_user' => 0]);
    }

    private function oVip(): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name'       => 'QA-284-VIP',
            'level'      => ((int) DB::table('o_vips')->max('level')) + 1,
            'price'      => 1000,
            'expire'     => 30,
            'img'        => 'qa/vip.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function activeUserVip(int $userId, int $vipId, int $level = 1): int
    {
        return DB::table('users_vips')->insertGetId([
            'type' => 0, 'user_id' => $userId, 'vip_id' => $vipId, 'level' => $level,
            'receive_type' => 'buy-vips-per', 'is_used' => 1, 'num_used' => 1, 'using' => 1,
            'days' => 30, 'qty' => 1, 'dash_user_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_deactivating_another_users_vip_is_404_and_the_victims_vip_is_untouched(): void
    {
        $vipDefId = $this->oVip();
        $victimVipId = $this->activeUserVip($this->victim->id, $vipDefId);

        Sanctum::actingAs($this->attacker);

        $response = $this->postJson('/api/vips/use', ['vip_id' => $victimVipId, 'type' => '0']);

        $response->assertStatus(404);

        $victimRow = DB::table('users_vips')->where('id', $victimVipId)->first();
        $this->assertSame(1, (int) $victimRow->is_used, "the attacker's request must not deactivate the victim's VIP");
    }

    public function test_activating_another_users_vip_is_also_404(): void
    {
        $vipDefId = $this->oVip();
        $victimVipId = $this->activeUserVip($this->victim->id, $vipDefId);
        DB::table('users_vips')->where('id', $victimVipId)->update(['using' => 0, 'is_used' => 0]);

        Sanctum::actingAs($this->attacker);

        $response = $this->postJson('/api/vips/use', ['vip_id' => $victimVipId, 'type' => '1']);

        $response->assertStatus(404);

        $victimRow = DB::table('users_vips')->where('id', $victimVipId)->first();
        $this->assertSame(0, (int) $victimRow->is_used, "the attacker's request must not activate the victim's VIP either");
    }

    public function test_the_owner_can_still_deactivate_their_own_vip(): void
    {
        $vipDefId = $this->oVip();
        $ownVipId = $this->activeUserVip($this->attacker->id, $vipDefId);

        Sanctum::actingAs($this->attacker);

        $response = $this->postJson('/api/vips/use', ['vip_id' => $ownVipId, 'type' => '0']);

        $response->assertStatus(200);
        $this->assertSame(0, (int) DB::table('users_vips')->where('id', $ownVipId)->value('is_used'));
    }
}
