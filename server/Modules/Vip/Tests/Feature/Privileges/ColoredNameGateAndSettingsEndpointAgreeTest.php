<?php

namespace Modules\Vip\Tests\Feature\Privileges;

use Modules\Mall\Enums\WareType;
use App\Models\User;
use Modules\Vip\Services\PrivilegeGate;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * voice-room/meow-live-backend#742 (device round, build 82): an account wearing VIP1 sees "Colored Name" ON in the VIP
 * Center card, while Settings -> Vip Privilege -> Color Name says "This package not allowed yet".
 *
 * The card is answered by the level's flag (vip_prev -> vip_privileges, PrivilegeGate, #735); the Settings screen
 * (GET /api/vips/settings) must give the same answer for the same account.
 */
class ColoredNameGateAndSettingsEndpointAgreeTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    /** a VIP level that carries the coloured-name flag (type 18) and a user who wears it; NO ware of type 18, NO pack */
    private function vip1Holder(): User
    {
        $level = random_int(100, 900);
        $vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'L' . $level, 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $privilege = DB::table('vip_privileges')->where('type', 18)->value('id') ?: DB::table('vip_privileges')->insertGetId([
            'name' => 'P18', 'title' => 't', 'img1' => 'a.png', 'img2' => 'b.png',
            'type' => 18, 'color' => '#ff0000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $privilege]);

        $user = $this->makeUser();
        DB::table('users_vips')->insert([
            'user_id' => $user->id, 'vip_id' => $vipId, 'level' => $level, 'is_used' => 1, 'expire' => time() + 86400 * 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function colorNameEntry(User $user): array
    {
        Sanctum::actingAs($user);
        $response = $this->getJson('/api/vips/settings')->assertOk();

        $entry = collect($response->json('data.privileges'))->firstWhere('type', 18);
        $this->assertNotNull($entry, 'the settings must list the coloured name');

        return $entry;
    }

    public function test_the_gate_and_the_settings_endpoint_agree_for_an_account_wearing_a_vip_level_with_colored_name(): void
    {
        DB::table('wares')->where('type', 18)->delete(); // behaviours have no ware any more (#735); the shape the device account has
        $user = $this->vip1Holder();

        $this->assertTrue((new PrivilegeGate())->has($user, WareType::ColoredName), 'precondition: the VIP Center card says allowed');

        $entry = $this->colorNameEntry($user);

        $this->assertTrue($entry['unlocked'], 'Settings -> Color Name must be unlocked when the gate allows it: ' . json_encode($entry));
    }

    public function test_a_user_without_the_level_is_not_allowed_by_either(): void
    {
        DB::table('wares')->where('type', 18)->delete();
        $this->vip1Holder();
        $other = $this->makeUser();

        $this->assertFalse((new PrivilegeGate())->has($other, WareType::ColoredName));
        $this->assertFalse($this->colorNameEntry($other)['unlocked']);
    }
}
