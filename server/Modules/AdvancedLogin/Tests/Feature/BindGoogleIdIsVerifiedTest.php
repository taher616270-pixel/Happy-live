<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Domain\Services\AuthService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionClass;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Tests\TestCase;

/**
 * POST /api/account/bind used to store the google_id the caller wrote in the body. Anyone could claim a victim's Google id
 * before the victim signed in, and the victim's Google sign-in then landed in the attacker's account (Adam, 2026-10-19).
 * The id stored is now the `sub` of an id_token Google signed for this app, and nothing the body names is trusted.
 */
final class BindGoogleIdIsVerifiedTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;

    private const VICTIM_SUB = 'google-sub-of-the-victim-1234567890';

    /** @param array<string,mixed>|false $payload what Google's verifier would answer for any token */
    private function googleSays(array|false $payload): void
    {
        $this->fakeGoogleToken($payload);
    }

    private function bind(User $user, array $body)
    {
        return $this->withToken($user->createToken('app')->plainTextToken)->postJson('/api/account/bind', $body);
    }

    private function member(string $phone): User
    {
        return User::factory()->create(['google_id' => null, 'facebook_id' => null, 'phone' => $phone]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.google_client_id' => 'x.apps.googleusercontent.com']);
    }

    public function test_a_google_id_in_the_body_without_a_token_stores_nothing(): void
    {
        $attacker = $this->member('+201000009991');

        $res = $this->bind($attacker, ['google_id' => self::VICTIM_SUB]);

        $this->assertFalse($res->json('success') === true, 'the bind must not report success');
        $this->assertNull($attacker->fresh()->google_id, 'bind stored a google_id that no Google token proved');
    }

    public function test_a_valid_token_for_another_sub_than_the_one_named_is_refused(): void
    {
        $attacker = $this->member('+201000009992');
        $this->googleSays(['sub' => 'the-attackers-own-sub', 'email_verified' => true]);

        $this->bind($attacker, ['id_token' => 'tok', 'google_id' => self::VICTIM_SUB]);

        $this->assertNull($attacker->fresh()->google_id, 'the body named a sub the token does not carry');
    }

    public function test_an_invalid_token_stores_nothing(): void
    {
        $attacker = $this->member('+201000009993');
        $this->googleSays(false);

        $this->bind($attacker, ['id_token' => 'forged']);

        $this->assertNull($attacker->fresh()->google_id);
    }

    public function test_without_a_configured_google_client_the_bind_is_refused_not_trusted(): void
    {
        $user = $this->member('+201000009994');
        config(['app.google_client_id' => '']);
        $this->googleSays(['sub' => self::VICTIM_SUB]);

        $this->bind($user, ['id_token' => 'tok']);

        $this->assertNull($user->fresh()->google_id, 'with no audience configured the token check is a no-op, so nothing may be stored');
    }

    public function test_a_valid_token_binds_its_sub_and_only_its_sub(): void
    {
        $user = $this->member('+201000009995');
        $this->googleSays(['sub' => 'google-sub-proven-by-the-token', 'email_verified' => true]);

        $res = $this->bind($user, ['id_token' => 'tok', 'google_id' => 'google-sub-proven-by-the-token']);

        $res->assertOk()->assertJsonPath('success', true);
        $this->assertSame('google-sub-proven-by-the-token', $user->fresh()->google_id);
    }

    public function test_the_token_alone_is_enough_and_a_taken_sub_is_refused(): void
    {
        $owner = $this->member('+201000009996');
        $this->googleSays(['sub' => 'google-sub-of-an-existing-account']);
        $this->bind($owner, ['id_token' => 'tok'])->assertOk();
        $this->assertSame('google-sub-of-an-existing-account', $owner->fresh()->google_id);

        $other = $this->member('+201000009997');
        $this->bind($other, ['id_token' => 'tok']);

        $this->assertNull($other->fresh()->google_id, 'one Google account belongs to one account');
    }

    public function test_facebook_id_ids_of_huawei_and_apple_in_the_body_are_never_stored(): void
    {
        $u = User::factory()->create(['google_id' => null, 'facebook_id' => null, 'huawei_id' => null, 'apple_id' => null, 'phone' => '+201000009998']);

        $this->bind($u, ['facebook_id' => 'fb-victim-777', 'huawei_id' => 'hw-victim', 'apple_id' => 'ap-victim']);

        $fresh = $u->fresh();
        $this->assertNull($fresh->facebook_id);
        $this->assertNull($fresh->huawei_id);
        $this->assertNull($fresh->apple_id);
    }

    public function test_the_victim_who_signs_in_with_google_never_lands_in_the_attackers_account(): void
    {
        $attacker = $this->member('+201000009999');
        $this->bind($attacker, ['google_id' => self::VICTIM_SUB]);

        $this->assertNull(app(\Modules\AdvancedLogin\Services\GoogleAccounts::class)->findByGoogleId(self::VICTIM_SUB), 'nothing answers to the victim\'s sub');
    }
}
