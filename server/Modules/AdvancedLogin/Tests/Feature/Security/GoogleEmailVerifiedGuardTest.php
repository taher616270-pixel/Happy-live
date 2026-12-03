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
 * voice-room/meow-live-backend#321 (MEDIUM, adversarial re-review).
 *
 * A verified id_token's `email` claim is only Google's record of which
 * address the account was CREATED with - `email_verified` is Google's claim
 * that it actually confirmed that address. loginWithGoogle() stored the
 * email regardless, so a Google account whose address was never confirmed
 * could still plant that (unverified) address into our users.email, which
 * findByEmail()/checkTrashedEmail() then treat as identity-worthy.
 */
class GoogleEmailVerifiedGuardTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private const URL = '/api/auth/login';

    private function mockVerifiedPayload(array $payload): void
    {
        $this->fakeGoogleToken($payload);
    }

    public function test_an_unverified_email_claim_is_never_stored_on_a_new_account(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-' . uniqid();
        $this->mockVerifiedPayload([
            'sub'            => $sub,
            'email'          => 'unverified@example.com',
            'email_verified' => false,
        ]);

        $response = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])
            ->postJson(self::URL, [
                'type'      => 'google',
                'id_token'  => 'irrelevant-the-verifier-is-mocked',
                'google_id' => $sub,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('users', ['google_id' => $sub, 'email' => null]);
        $this->assertDatabaseMissing('users', ['email' => 'unverified@example.com']);
    }

    public function test_a_verified_email_claim_is_stored_on_a_new_account(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $sub = 'sub-' . uniqid();
        $email = 'verified-' . uniqid() . '@example.com';
        $this->mockVerifiedPayload([
            'sub'            => $sub,
            'email'          => $email,
            'email_verified' => true,
        ]);

        $response = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])
            ->postJson(self::URL, [
                'type'      => 'google',
                'id_token'  => 'irrelevant-the-verifier-is-mocked',
                'google_id' => $sub,
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('users', ['google_id' => $sub, 'email' => $email]);
    }

    public function test_an_unverified_email_cannot_restore_someone_elses_trashed_account(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $victimId = User::factory()->create(['email' => 'victim@example.com'])->id;
        User::find($victimId)->delete();

        $sub = 'attacker-sub-' . uniqid();
        $this->mockVerifiedPayload([
            'sub'            => $sub,
            'email'          => 'victim@example.com',
            'email_verified' => false,
        ]);

        $response = $this->withHeaders(['X-Device-Token' => 'device-' . uniqid()])
            ->postJson(self::URL, [
                'type'      => 'google',
                'id_token'  => 'irrelevant-the-verifier-is-mocked',
                'google_id' => $sub,
            ]);

        $response->assertOk();
        $this->assertNotNull(User::onlyTrashed()->find($victimId), 'the victim account must stay deleted');
        $this->assertDatabaseHas('users', ['google_id' => $sub]);
    }
}
