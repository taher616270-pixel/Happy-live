<?php

namespace Modules\SwitchAccount\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SwitchAccount\Entities\UserAccount;
use Modules\SwitchAccount\Http\Controllers\SwitchAccountController;

/**
 * Authentication guards for Modules/SwitchAccount — POST /api/switch-account
 * (Modules/SwitchAccount/Http/Controllers/SwitchAccountController.php).
 *
 * This endpoint MINTS A SANCTUM TOKEN. It is not a reward path, it is an
 * authentication path: whatever account it names in the response is an account
 * the caller can then drive with full API rights. It had zero test coverage.
 *
 * The contract it is supposed to enforce:
 *   - `key` names a user_accounts link row, and the caller must be one of the
 *     two sides of that link;
 *   - `token` must be a live (<= 14 day old) personal access token belonging to
 *     the OTHER side of that link, proving the caller really holds it;
 *   - and the token that comes back must be for that other side — nobody else.
 *
 * The third clause is the one under test here.
 */
class SwitchAccountTokenIssuanceTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user_accounts', 'personal_access_tokens'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function makeAccount(): User
    {
        return $this->makeUser(['notification_id' => null, 'device_token' => 'qa-device-' . uniqid()]);
    }

    /** A pair of accounts linked on one device, as add_account would leave them. */
    private function linkPair(User $parent, User $child): UserAccount
    {
        return UserAccount::create([
            'parent_user_id' => $parent->id,
            'child_user_id'  => $child->id,
            'device_token'   => $parent->device_token,
            'key'            => (string) \Illuminate\Support\Str::uuid(),
            'expire'         => 30,
        ]);
    }

    /** Which user a freshly issued plaintext token authenticates as. */
    private function tokenOwnerId(string $plainTextToken): ?int
    {
        [$id] = explode('|', $plainTextToken, 2);

        return DB::table('personal_access_tokens')->where('id', $id)->value('tokenable_id');
    }

    /**
     * Calls the endpoint the way the app does: a real bearer token, because
     * the CheckLatestToken middleware rejects the transient token that
     * actingAs() would install.
     */
    private function callSwitch(User $actor, array $payload): array
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . $this->sessionTokenFor($actor))
            ->postJson('/api/switch-account', $payload);

        return [$response, $response->json()];
    }

    private function sessionTokenFor(User $actor): string
    {
        return $actor->createToken('api_token')->plainTextToken;
    }

    // --------------------------------------------------------------- happy path

    public function test_switching_to_the_linked_account_returns_a_token_for_that_account(): void
    {
        $me    = $this->makeAccount();
        $mine2 = $this->makeAccount();

        $link       = $this->linkPair($me, $mine2);
        $otherToken = $mine2->createToken('api_token')->plainTextToken;

        [$response, $body] = $this->callSwitch($me, [
            'key'   => $link->key,
            'token' => $otherToken,
            'id'    => $mine2->id,
        ]);

        $response->assertOk();
        $this->assertSame($mine2->id, $body['data']['id'] ?? null);
        $this->assertSame(
            $mine2->id,
            $this->tokenOwnerId($body['data']['auth_token']),
            'Switching to my own linked second account must return a token for that account.'
        );
    }

    // ------------------------------------------------------------ authorization

    public function test_a_stranger_cannot_switch_using_someone_elses_link_key(): void
    {
        $a = $this->makeAccount();
        $b = $this->makeAccount();
        $stranger = $this->makeAccount();

        $link  = $this->linkPair($a, $b);
        $token = $b->createToken('api_token')->plainTextToken;

        [$response, $body] = $this->callSwitch($stranger, [
            'key'   => $link->key,
            'token' => $token,
            'id'    => $b->id,
        ]);

        $this->assertNotSame(1, $body['status'] ?? $body['success'] ?? null);
        $this->assertNull(
            $body['data']['auth_token'] ?? null,
            'A caller who is on neither side of the link must never be handed a token.'
        );
    }

    public function test_a_token_older_than_two_weeks_cannot_be_used_to_switch(): void
    {
        $me    = $this->makeAccount();
        $mine2 = $this->makeAccount();

        $link       = $this->linkPair($me, $mine2);
        $otherToken = $mine2->createToken('api_token')->plainTextToken;

        [$tokenId] = explode('|', $otherToken, 2);
        DB::table('personal_access_tokens')->where('id', $tokenId)
            ->update(['created_at' => now()->subDays(30)]);

        [, $body] = $this->callSwitch($me, [
            'key'   => $link->key,
            'token' => $otherToken,
            'id'    => $mine2->id,
        ]);

        $this->assertNull(
            $body['data']['auth_token'] ?? null,
            'A personal access token older than 14 days must not authorise a switch.'
        );
    }

    public function test_a_forged_token_string_cannot_be_used_to_switch(): void
    {
        $me    = $this->makeAccount();
        $mine2 = $this->makeAccount();

        $link       = $this->linkPair($me, $mine2);
        $realToken  = $mine2->createToken('api_token')->plainTextToken;
        [$tokenId]  = explode('|', $realToken, 2);

        [, $body] = $this->callSwitch($me, [
            'key'   => $link->key,
            'token' => $tokenId . '|totally-made-up-secret',
            'id'    => $mine2->id,
        ]);

        $this->assertNull(
            $body['data']['auth_token'] ?? null,
            'A token id with the wrong secret must not authorise a switch.'
        );
    }

    // ------------------------------------------------------------ THE ONE THAT HURTS

    /**
     * BUG (open, account takeover): SwitchAccountController::switch_account()
     * validates the link (`key`) and validates the counterparty's token
     * (`token`) — and then issues the new session for a completely unrelated
     * input:
     *
     *     $new_account = User::find($request->id);
     *     $token = $new_account->createToken('api_token')->plainTextToken;
     *
     * `$request->id` is never compared to $otherUser, never compared to the
     * link, never validated at all. Any user who has legitimately linked two of
     * their OWN accounts — which is the entire purpose of the feature, and is
     * self-service through /api/add-account — passes every check with their own
     * credentials and then names any victim's user id in `id`. The response
     * carries a live sanctum token for that victim.
     *
     * The victim's row is also flipped to is_logout = 0 on the way out, so the
     * takeover leaves the account looking normally signed in.
     *
     * FAILS until switch_account issues the token for $otherUser (the account
     * the validated link and the validated token actually point at).
     */
    public function test_switch_cannot_mint_a_token_for_an_account_that_is_not_the_linked_one(): void
    {
        $attacker  = $this->makeAccount();
        $attacker2 = $this->makeAccount();   // the attacker's own second account
        $victim    = $this->makeAccount();   // a stranger, linked to nobody

        $link       = $this->linkPair($attacker, $attacker2);
        $ownToken   = $attacker2->createToken('api_token')->plainTextToken;

        [, $body] = $this->callSwitch($attacker, [
            'key'   => $link->key,     // the attacker's own, valid link
            'token' => $ownToken,      // the attacker's own, valid token
            'id'    => $victim->id,    // <- unvalidated
        ]);

        $issuedFor = isset($body['data']['auth_token'])
            ? $this->tokenOwnerId($body['data']['auth_token'])
            : null;

        $this->assertNotSame(
            $victim->id,
            $issuedFor,
            'ACCOUNT TAKEOVER: /api/switch-account minted a live sanctum token for user '
            . $victim->id . ', who is on neither side of the validated link. '
            . 'switch_account() authorises against $user_account/$otherUser and then calls '
            . 'User::find($request->id)->createToken() on an unvalidated request field.'
        );

        $this->assertSame(
            0,
            (int) DB::table('personal_access_tokens')
                ->where('tokenable_id', $victim->id)
                ->count(),
            'No token may exist for a user who was never part of the switch.'
        );
    }

    /**
     * The same hole, stated as the positive rule: the issued session must
     * belong to the account the validated link points at, and to no other.
     */
    public function test_the_issued_session_always_belongs_to_the_counterparty_of_the_link(): void
    {
        $me       = $this->makeAccount();
        $mine2    = $this->makeAccount();
        $outsider = $this->makeAccount();

        $link     = $this->linkPair($me, $mine2);
        $ownToken = $mine2->createToken('api_token')->plainTextToken;

        [, $body] = $this->callSwitch($me, [
            'key'   => $link->key,
            'token' => $ownToken,
            'id'    => $outsider->id,
        ]);

        $reportedId = $body['data']['id'] ?? null;

        $this->assertNotSame(
            $outsider->id,
            $reportedId,
            'switch-account reported a session for user ' . $outsider->id
            . ' while the validated link was ' . $me->id . ' <-> ' . $mine2->id . '.'
        );
    }

    /**
     * Defensive: a malformed `token` (no "|" separator) reaches
     * isTokenFromLastTwoWeeks(), which destructures it with
     * `[$id, $plainToken] = explode('|', $tokenString)` and has no guard. That
     * is an unhandled "Undefined array key 1" — a 500 on an unauthenticated
     * shape, not a 422.
     */
    public function test_a_malformed_token_is_rejected_not_crashed_on(): void
    {
        $me    = $this->makeAccount();
        $mine2 = $this->makeAccount();
        $link  = $this->linkPair($me, $mine2);

        $response = $this->withHeader('Authorization', 'Bearer ' . $this->sessionTokenFor($me))
            ->postJson('/api/switch-account', [
                'key'   => $link->key,
                'token' => 'no-pipe-in-here',
                'id'    => $mine2->id,
            ]);

        $this->assertLessThan(
            500,
            $response->getStatusCode(),
            'A token string with no "|" must be rejected cleanly. '
            . 'isTokenFromLastTwoWeeks() destructures explode("|", $token) without checking the shape.'
        );
    }

    /**
     * The controller class is loaded directly here only to keep the reference
     * explicit for whoever fixes this: the whole hole is four lines inside
     * switch_account().
     */
    public function test_controller_under_test_is_the_shipped_one(): void
    {
        $this->assertTrue(
            method_exists(SwitchAccountController::class, 'switch_account'),
            'SwitchAccountController::switch_account() is the method these guards cover.'
        );
    }
}
