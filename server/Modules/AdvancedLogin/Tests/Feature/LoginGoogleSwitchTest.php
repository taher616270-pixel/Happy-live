<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use App\Support\AuthConfigCheck;
use App\Support\Identity\FirstInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * Google is part of advanced_login: the base asks the registry for the method named by `type`, so a closed switch makes Google exactly
 * "not a method", on login, on bind and in what the app is told. The identity rules themselves (the token's sub, never the body's
 * id; the audience guard; the verified-email rule) are pinned by the Security tests of the same method.
 */
class LoginGoogleSwitchTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private function closeGoogle(): void
    {
        DB::table('app_features')->updateOrInsert(
            ['slug' => 'advanced_login'],
            ['name' => 'Advanced Login Feature', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]
        );
        Cache::forget('app_feature_status_advanced_login');
    }

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_advanced_login');
        FirstInfo::flush();
        parent::tearDown();
    }

    public function test_open_google_signs_a_new_account_in_and_lets_it_straight_in_when_no_feature_asks_for_details(): void
    {
        FirstInfo::flush();
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-open-' . uniqid();
        $this->fakeGoogleToken(['sub' => $sub, 'email_verified' => false]);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'google', 'id_token' => 'x', 'google_id' => $sub, 'name' => 'New One',
        ]);

        $r->assertOk();
        $this->assertFalse((bool) $r->json('data.is_first'));
        $this->assertFalse((bool) $r->json('data.needs_info'));
        $this->assertDatabaseHas('users', ['google_id' => $sub]);
    }

    public function test_a_new_google_account_is_held_for_details_when_a_feature_says_a_field_is_missing(): void
    {
        FirstInfo::flush();
        FirstInfo::register('al_fake_fields', fn (User $u) => ['birthday']);
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-held-' . uniqid();
        $this->fakeGoogleToken(['sub' => $sub, 'email_verified' => false]);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'google', 'id_token' => 'x', 'google_id' => $sub, 'name' => 'New One',
        ]);

        $r->assertOk();
        $this->assertTrue((bool) $r->json('data.needs_info'));
        $this->assertTrue((bool) $r->json('data.is_first'));
        $this->assertSame(['birthday'], $r->json('data.missing_info'));
    }

    public function test_a_returning_google_user_is_not_first(): void
    {
        FirstInfo::flush();
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-back-' . uniqid();
        User::factory()->create(['google_id' => $sub]);
        $this->fakeGoogleToken(['sub' => $sub]);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'google', 'id_token' => 'x', 'google_id' => $sub,
        ]);

        $r->assertOk();
        $this->assertFalse((bool) $r->json('data.is_first'));
    }

    public function test_closed_google_is_not_a_login_method(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-closed-' . uniqid();
        $this->fakeGoogleToken(['sub' => $sub]);
        $this->closeGoogle();

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'google', 'id_token' => 'x', 'google_id' => $sub,
        ]);

        $r->assertStatus(422);
        $this->assertSame(__('errors.auth.invalid_login_method'), $r->json('message'));
        $this->assertDatabaseMissing('users', ['google_id' => $sub]);
    }

    public function test_closed_google_refuses_a_bind_instead_of_dropping_it(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $user = User::factory()->create(['google_id' => null]);
        $this->fakeGoogleToken(['sub' => 'sub-bind-closed']);
        $this->closeGoogle();

        $r = $this->withToken($user->createToken('app')->plainTextToken)
            ->postJson('/api/account/bind', ['id_token' => 'x']);

        $r->assertStatus(407);
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_the_client_id_reaches_the_app_only_while_google_is_open(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'google_client_id'], ['value' => 'client-id-for-this-test']);
        Cache::flush();

        $open = $this->getJson('/api/firebase-config');
        $open->assertOk();
        $this->assertSame('client-id-for-this-test', $open->json('data.googleClientId'));

        $this->closeGoogle();
        Cache::forget('firebase_config');
        $closed = $this->getJson('/api/firebase-config');
        $this->assertNull($closed->json('data.googleClientId'));
    }

    public function test_auth_check_reports_google_as_off_when_it_is_closed(): void
    {
        $this->closeGoogle();

        $row = collect(AuthConfigCheck::run())->firstWhere('provider', 'google');

        $this->assertSame(AuthConfigCheck::OFF, $row['status']);
    }

    public function test_a_google_id_in_the_body_that_is_not_the_tokens_fails_loudly(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $victim = User::factory()->create(['google_id' => 'victim-sub-' . uniqid()]);
        $this->fakeGoogleToken(['sub' => 'attacker-sub-' . uniqid()]);

        $r = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])->postJson('/api/auth/login', [
            'type' => 'google', 'id_token' => 'x', 'google_id' => $victim->google_id,
        ]);

        $r->assertStatus(422);
        $this->assertSame('google_id does not match the verified token', $r->json('message'));
    }
}
