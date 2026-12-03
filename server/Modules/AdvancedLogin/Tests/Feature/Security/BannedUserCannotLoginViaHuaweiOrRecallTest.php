<?php

namespace Modules\AdvancedLogin\Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#301/#302 (adversarial re-review).
 *
 * canLogin() (status == 1) is checked after phone_pass, Google and Apple
 * login, but loginWithHuawei() and recallAccount() never called it - a
 * banned (status != 1) account's owner (or Huawei/recall's provider
 * verification proved they were the owner) could still get a working
 * auth_token through either of these two paths.
 */
class BannedUserCannotLoginViaHuaweiOrRecallTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    public function test_a_banned_user_is_refused_on_huawei_login(): void
    {
        $user = User::factory()->create(['huawei_id' => 'banned-huawei-sub', 'status' => 0]);

        config(['loginhuawei.client_id' => 'our-huawei-app']);
        Http::fake([
            'oauth-login.cloud.huawei.com/*' => Http::response(['sub' => 'banned-huawei-sub', 'aud' => 'our-huawei-app'], 200),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'type'      => 'huawei',
            'huawei_id' => 'banned-huawei-sub',
            'id_token'  => 'genuinely-verifies',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'You are blocked');
    }

    public function test_a_banned_user_is_refused_on_recall(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);

        $victimId = User::factory()->create(['google_id' => 'banned-google-sub', 'status' => 0])->id;
        User::find($victimId)->delete();

        $this->fakeGoogleToken(['sub' => 'banned-google-sub']);

        $response = $this->postJson('/api/auth/recall-account', [
            'type'     => 'google',
            'id_token' => 'irrelevant-the-verifier-is-mocked',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'You are blocked');
    }
}
