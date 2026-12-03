<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\AuthConfigCheck;
use App\Support\Identity\FirstInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\LoginApple\Tests\Support\FakesAppleToken;
use Tests\TestCase;

/**
 * login_huawei and login_apple are add-ons: the base asks the registry for the method named by `type`, so a closed switch makes the
 * method exactly "not a method" on login, and the identity is what the provider signed (Huawei's tokeninfo, Apple's keys + our audience).
 */
class LoginHuaweiAppleSwitchTest extends TestCase
{
    use DatabaseTransactions;
    use FakesAppleToken;

    private function close(string $slug): void
    {
        DB::table('app_features')->updateOrInsert(
            ['slug' => $slug],
            ['name' => $slug, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget("app_feature_status_{$slug}");
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_login_huawei');
        Cache::forget('app_feature_status_login_apple');
        FirstInfo::flush();
        parent::tearDown();
    }

    private function huaweiTokenInfo(array $answer, int $status = 200): void
    {
        config(['loginhuawei.client_id' => 'our-huawei-app']);   // a token is accepted only when its audience is ours
        Http::fake(['oauth-login.cloud.huawei.com/*' => Http::response($answer + ['aud' => 'our-huawei-app'], $status)]);
    }

    private function loginHuawei(string $id, array $extra = [])
    {
        return $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', array_merge([
            'type' => 'huawei', 'huawei_id' => $id, 'id_token' => 'token', 'name' => 'Hua Wei',
        ], $extra));
    }

    public function test_a_verified_huawei_token_creates_the_account_and_lets_it_straight_in_when_no_feature_asks_for_details(): void
    {
        FirstInfo::flush();
        $id = 'union-' . uniqid();
        $this->huaweiTokenInfo(['union_id' => $id]);

        $r = $this->loginHuawei($id);

        $r->assertOk();
        $this->assertFalse((bool) $r->json('data.is_first'));
        $this->assertFalse((bool) $r->json('data.needs_info'));
        $this->assertDatabaseHas('users', ['huawei_id' => $id]);
    }

    public function test_an_existing_huawei_account_is_checked_against_the_token_too(): void
    {
        $id = 'union-' . uniqid();
        User::factory()->create(['huawei_id' => $id]);
        $this->huaweiTokenInfo(['union_id' => 'somebody-elses-union-id']);

        $this->loginHuawei($id)->assertStatus(422);
    }

    public function test_a_token_huawei_refuses_logs_nobody_in(): void
    {
        $id = 'union-' . uniqid();
        $this->huaweiTokenInfo(['error' => 'invalid'], 400);

        $this->loginHuawei($id)->assertStatus(422);
        $this->assertDatabaseMissing('users', ['huawei_id' => $id]);
    }

    public function test_closed_huawei_is_not_a_login_method(): void
    {
        $id = 'union-' . uniqid();
        $this->huaweiTokenInfo(['union_id' => $id]);
        $this->close('login_huawei');

        $r = $this->loginHuawei($id);

        $r->assertStatus(422);
        $this->assertSame(__('errors.auth.invalid_login_method'), $r->json('message'));
        $this->assertDatabaseMissing('users', ['huawei_id' => $id]);
    }

    private function appleClaims(array $extra = []): object
    {
        config(['apple.apple_client_id' => 'com.our.app']);
        Setting::updateOrCreate(['key' => 'apple_client_id'], ['value' => 'com.our.app']);

        return (object) array_merge(['sub' => 'apple-sub-' . uniqid(), 'aud' => 'com.our.app', 'iss' => 'https://appleid.apple.com'], $extra);
    }

    public function test_a_verified_apple_token_creates_the_account_with_the_tokens_email(): void
    {
        FirstInfo::flush();
        $claims = $this->appleClaims(['email' => 'real@example.com']);
        $this->fakeAppleToken($claims);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'apple', 'id_token' => 'x', 'email' => 'body@example.com',
        ]);

        $r->assertOk();
        $this->assertFalse((bool) $r->json('data.is_first'));
        $this->assertFalse((bool) $r->json('data.needs_info'));
        $this->assertDatabaseHas('users', ['apple_id' => $claims->sub, 'email' => 'real@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'body@example.com']);
    }

    public function test_a_new_apple_account_is_held_for_details_when_a_feature_says_a_field_is_missing(): void
    {
        FirstInfo::flush();
        FirstInfo::register('al_fake_fields', fn (User $u) => ['country']);
        $claims = $this->appleClaims(['email' => 'held@example.com']);
        $this->fakeAppleToken($claims);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'apple', 'id_token' => 'x',
        ]);

        $r->assertOk();
        $this->assertTrue((bool) $r->json('data.needs_info'));
        $this->assertSame(['country'], $r->json('data.missing_info'));
    }

    public function test_closed_apple_is_not_a_login_method(): void
    {
        $claims = $this->appleClaims();
        $this->fakeAppleToken($claims);
        $this->close('login_apple');

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'apple', 'id_token' => 'x',
        ]);

        $r->assertStatus(422);
        $this->assertSame(__('errors.auth.invalid_login_method'), $r->json('message'));
        $this->assertDatabaseMissing('users', ['apple_id' => $claims->sub]);
    }

    public function test_auth_check_reports_both_as_off_when_closed_and_a_missing_key_only_when_the_client_ships_them(): void
    {
        $this->close('login_huawei');
        $this->close('login_apple');
        $rows = collect(AuthConfigCheck::run(['apple', 'huawei']));
        $this->assertSame(AuthConfigCheck::OFF, $rows->firstWhere('provider', 'huawei')['status']);
        $this->assertSame(AuthConfigCheck::OFF, $rows->firstWhere('provider', 'apple')['status']);

        DB::table('app_features')->whereIn('slug', ['login_huawei', 'login_apple'])->update(['status' => 1]);
        Cache::forget('app_feature_status_login_huawei');
        Cache::forget('app_feature_status_login_apple');
        config(['apple.apple_client_id' => '', 'loginhuawei.client_id' => '']);
        Setting::updateOrCreate(['key' => 'apple_client_id'], ['value' => '']);
        Setting::updateOrCreate(['key' => 'huawei_client_id'], ['value' => '']);

        $required = collect(AuthConfigCheck::run(['apple', 'huawei']));
        $this->assertSame(AuthConfigCheck::MISSING, $required->firstWhere('provider', 'apple')['status']);
        $this->assertSame(AuthConfigCheck::MISSING, $required->firstWhere('provider', 'huawei')['status']);

        $optional = collect(AuthConfigCheck::run([]));
        $this->assertSame(AuthConfigCheck::OPTIONAL, $optional->firstWhere('provider', 'apple')['status']);
    }
}
