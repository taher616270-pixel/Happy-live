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
 * voice-room/meow-live-backend#302.
 *
 * /api/auth/recall-account was unauthenticated (by necessity - the caller has
 * no session yet) AND unverified: it matched accounts on a bare
 * email/google_id read straight from the body, with `orWhere` written outside
 * the onlyTrashed()/withTrashed() closure so the trashed condition never
 * actually scoped the google_id branch. That let anyone who knew a LIVE
 * account's email or google_id reach it here - restore() on an already-active
 * row is a silent no-op that still hands out a fresh token, and `status=0`
 * forceDelete()'d that same live row and rebuilt it from body fields.
 *
 * The fix requires the same provider-token verification login() uses before
 * any restore ever runs, and drops the forceDelete/recreate branch entirely:
 * grep of C:\...\_wt\inv-app\lib turned up zero callers of this endpoint, so
 * there is no legitimate client behavior left to preserve for that branch.
 */
class RecallAccountRequiresProviderVerificationTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private const URL = '/api/auth/recall-account';

    private function mockVerifiedPayload(array $payload): void
    {
        $this->fakeGoogleToken($payload);
    }

    public function test_a_request_with_no_provider_token_at_all_cannot_touch_a_live_account(): void
    {
        $victim = User::factory()->create([
            'google_id' => 'victim-google-sub',
            'email'     => 'victim-' . uniqid() . '@example.com',
        ]);

        // Exactly the old exploit payload: email/google_id, no type, no token.
        $response = $this->postJson(self::URL, [
            'email'     => $victim->email,
            'google_id' => 'victim-google-sub',
            'status'    => 0,
        ]);

        $response->assertStatus(422);

        $fresh = $victim->fresh();
        $this->assertNotNull($fresh, 'the live account must not be forceDeleted');
        $this->assertNull($fresh->deleted_at, 'the live account must not be soft-deleted either');
        $this->assertSame(0, $fresh->tokens()->count());
    }

    public function test_a_deleted_victim_with_no_token_at_all_is_refused_and_stays_deleted(): void
    {
        $victim = User::factory()->create(['google_id' => 'victim-google-sub']);
        $victim->delete();

        // No type, no id_token - just the identifiers, exactly what the
        // original unauthenticated exploit payload looked like.
        $response = $this->postJson(self::URL, [
            'email'     => $victim->email,
            'google_id' => 'victim-google-sub',
        ]);

        $response->assertStatus(422);
        $this->assertNotNull(User::onlyTrashed()->find($victim->id), 'the deleted account must stay deleted');
        $this->assertSame(0, User::withTrashed()->find($victim->id)->tokens()->count());
    }

    public function test_a_declared_type_without_an_id_token_is_refused(): void
    {
        $victim = User::factory()->create(['google_id' => 'victim-google-sub']);

        $response = $this->postJson(self::URL, [
            'type'      => 'google',
            'google_id' => 'victim-google-sub',
        ]);

        $response->assertStatus(422);
        $this->assertSame(0, $victim->fresh()->tokens()->count());
    }

    public function test_a_verified_token_for_someone_else_cannot_recall_this_account(): void
    {
        $victim = User::factory()->create(['google_id' => 'victim-google-sub']);
        $victim->delete();

        $this->mockVerifiedPayload(['sub' => 'attacker-google-sub', 'email' => 'attacker@example.com']);

        $response = $this->postJson(self::URL, [
            'type'     => 'google',
            'id_token' => 'irrelevant-the-verifier-is-mocked',
        ]);

        $response->assertStatus(422);
        $this->assertNotNull(User::onlyTrashed()->find($victim->id), 'the victim account must stay deleted');
    }

    public function test_the_repository_lookup_never_returns_a_live_row_even_on_a_google_id_match(): void
    {
        $live = User::factory()->create(['google_id' => 'shared-google-sub']);

        $found = app(UserRepository::class)->findTrashedAccountForRecall(['google_id' => 'shared-google-sub']);

        $this->assertNull($found, 'onlyTrashed() must exclude a live account regardless of which identifier matches');
        $this->assertNotNull($live->fresh(), 'the lookup itself must not mutate anything');
    }

    public function test_a_genuinely_deleted_account_is_restored_after_a_verified_token(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);

        $trashedId = User::factory()->create([
            'google_id'    => 'victim-google-sub',
            'device_token' => 'existing-device-' . uniqid(),
        ])->id;
        User::find($trashedId)->delete();

        $this->mockVerifiedPayload(['sub' => 'victim-google-sub', 'email' => null]);

        $response = $this->postJson(self::URL, [
            'type'     => 'google',
            'id_token' => 'irrelevant-the-verifier-is-mocked',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $trashedId);

        $restored = User::find($trashedId);
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
        $this->assertSame(1, $restored->tokens()->count());
    }
}
