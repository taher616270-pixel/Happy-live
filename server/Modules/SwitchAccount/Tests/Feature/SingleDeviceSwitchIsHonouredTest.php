<?php

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * One device per account is a fixed rule (owner 2026-10-22): signing in on a second device ends the first one's session ("Another device
 * login with your account"), and there is no setting, seeder row or form field that loosens it.
 */
class SingleDeviceSwitchIsHonouredTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_second_device_ends_the_first_ones_session(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('api_token');
        $second = $user->createToken('api_token');

        \App\Models\UserDevicesHistory::create(['user_id' => $user->id, 'device_name' => 'Pixel 8 (the new phone)']);

        $this->withToken($first->plainTextToken)->getJson('/api/my-data')->assertStatus(505)
            ->assertJsonPath('data.device_name', 'Pixel 8 (the new phone)');
        $this->withToken($second->plainTextToken)->getJson('/api/my-data')->assertOk();
    }

    public function test_the_rule_has_no_setting_anywhere(): void
    {
        DB::table('configs')->where('name', 'login_from_only_one_device')->delete();

        foreach ([
            'app/Http/Middleware/CheckLatestToken.php',
            'app/Http/Controllers/Api/V1/UserController.php',
            'Modules/SwitchAccount/Support/AccountProof.php',
            'app/Http/Controllers/Api/V1/ConfigController.php',
        ] as $file) {
            $this->assertStringNotContainsString('login_from_only_one_device', file_get_contents(base_path($file)), $file . ' still names the retired setting');
        }
    }

    public function test_the_commented_out_reader_is_gone(): void
    {
        $this->assertStringNotContainsString('logoutAsConfiguration', file_get_contents(base_path('app/Domain/Services/AuthService.php')));
    }
}
