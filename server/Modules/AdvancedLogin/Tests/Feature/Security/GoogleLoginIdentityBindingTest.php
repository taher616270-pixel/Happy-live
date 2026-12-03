<?php

namespace Modules\AdvancedLogin\Tests\Feature\Security;

use App\Domain\Repositories\UserRepository;
use App\Domain\Services\AuthService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#321.
 *
 * loginWithGoogle() verified the id_token's signature/audience, then threw
 * the verified payload's `sub` away and looked the account up by
 * $request['google_id'] instead - a value the caller writes. Send a valid
 * id_token for YOUR OWN Google account plus someone else's google_id in the
 * body and the old code logged you into their account.
 *
 * Google_Client::verifyIdToken() itself talks to Google's cert endpoint over
 * a raw Guzzle client, which Http::fake() cannot intercept. The seam these
 * tests substitute is AuthService::verifyGoogleTokenLogin() - the one method
 * that wraps that call - via a constructor-backed partial mock, so every
 * other line of AuthService (identity binding, the repository, rule(),
 * createToken()) still runs for real through the real route.
 */
class GoogleLoginIdentityBindingTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private const URL = '/api/auth/login';

    private function mockVerifiedPayload(array $payload): void
    {
        $this->fakeGoogleToken($payload);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type'         => 'google',
            'id_token'     => 'irrelevant-the-verifier-is-mocked',
            'google_id'    => 'placeholder-google-id',
            'email'        => 'attacker-' . uniqid() . '@example.com',
            'name'         => 'Attacker',
            'uid'         => 'uid-' . uniqid(),
            'device_token' => 'device-' . uniqid(),
        ], $overrides);
    }

    public function test_a_verified_token_cannot_log_into_the_google_id_named_in_the_body(): void
    {
        $victim = User::factory()->create(['google_id' => 'victim-google-sub']);

        // The token is genuinely valid - for the attacker's own account.
        $this->mockVerifiedPayload(['sub' => 'attacker-google-sub', 'email' => 'attacker@example.com']);

        $response = $this->postJson(self::URL, $this->payload(['google_id' => 'victim-google-sub']));

        $response->assertStatus(422);
        $this->assertSame(0, $victim->fresh()->tokens()->count());
    }

    public function test_a_missing_sub_in_the_verified_payload_is_refused(): void
    {
        $this->mockVerifiedPayload(['email' => 'attacker@example.com']);

        $response = $this->postJson(self::URL, $this->payload(['google_id' => 'anything']));

        $response->assertStatus(422);
    }

    public function test_a_blank_google_client_id_refuses_login_instead_of_skipping_the_audience_check(): void
    {
        config(['app.google_client_id' => '']);

        $response = $this->postJson(self::URL, $this->payload());

        $response->assertStatus(422);
    }

    public function test_the_owner_of_the_verified_token_still_logs_into_their_own_existing_account(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);

        $victim = User::factory()->create([
            'google_id'    => 'victim-google-sub',
            'device_token' => 'existing-device-' . uniqid(),
        ]);

        $this->mockVerifiedPayload(['sub' => 'victim-google-sub', 'email' => $victim->email]);

        $response = $this->postJson(self::URL, $this->payload(['google_id' => 'victim-google-sub']));

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.id', $victim->id);
        $this->assertSame(1, $victim->fresh()->tokens()->count());
    }

    public function test_a_brand_new_google_account_can_still_be_created(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);

        $sub = 'new-google-sub-' . uniqid();
        $email = 'new-' . uniqid() . '@example.com';
        $this->mockVerifiedPayload(['sub' => $sub, 'email' => $email]);

        $response = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])
            ->postJson(self::URL, $this->payload(['google_id' => $sub, 'email' => $email]));

        $response->assertOk();
        $this->assertDatabaseHas('users', ['google_id' => $sub]);
    }
}
