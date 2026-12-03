<?php

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Contracts\Auth\LoginMethod;
use App\Models\User;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AdvancedLogin\Tests\Support\FakesGoogleToken;
use Modules\LoginPhone\Tests\Support\FakesPhoneFirebase;
use Tests\TestCase;

/**
 * POST account/bind asks every installed sign-in method to bind its own identity, and the first one that binds ends the loop: one
 * request binds one identity, never two. A request that carries a second identity is refused as a whole, not half-applied.
 */
class BindOneIdentityAtATimeTest extends TestCase
{
    use DatabaseTransactions;
    use FakesGoogleToken;
    use FakesPhoneFirebase;

    private function bindRequest(User $user, array $body)
    {
        return $this->withToken($user->createToken('app')->plainTextToken)->postJson('/api/account/bind', $body);
    }

    /** a third method that counts how often it is asked to bind */
    private function registerSpy(): object
    {
        $spy = new class implements LoginMethod, \App\Contracts\Auth\BindsIdentity {
            public int $asked = 0;

            public function type(): string
            {
                return 'spy_bind';
            }

            public function feature(): ?string
            {
                return null;
            }

            public function loginRules(Request $request): array
            {
                return [];
            }

            public function registerRules(Request $request): array
            {
                return [];
            }

            public function authenticate(array $fields): \App\Models\User|JsonResponse
            {
                return response()->json([], 422);
            }

            public function register(Request $request): \App\Models\User|JsonResponse
            {
                return response()->json([], 422);
            }

            public function recallIdentity(Request $request): array
            {
                return [];
            }

            public function clientConfig(): array
            {
                return [];
            }

            public function carriesIdentity(Request $request): bool
            {
                return false;
            }

            public function holdsIdentity(User $user): bool
            {
                return false;
            }

            public function bindIdentity(User $user, Request $request): bool
            {
                $this->asked++;

                return false;
            }
        };
        $this->app->make(AuthMethodRegistry::class)->register($spy);

        return $spy;
    }

    public function test_the_loop_stops_at_the_first_method_that_binds(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $user = User::factory()->create(['phone' => null, 'google_id' => null]);
        $phone = '+201000000501';
        $this->fakePhoneFirebaseClaims(['phone_number' => $phone, 'sub' => 'firebase-uid-one']);
        $this->fakeGoogleToken(['sub' => 'google-sub-one']);
        $spy = $this->registerSpy();

        // the spy is registered after the phone and Google methods: a bind that one of them took must never reach it
        $this->bindRequest($user, ['phone' => $phone, 'password' => 'a-real-password', 'firebase_id_token' => 't'])->assertOk();

        $this->assertSame($phone, $user->fresh()->phone);
        $this->assertNull($user->fresh()->google_id);
        $this->assertSame(0, $spy->asked);
    }

    public function test_a_request_carrying_two_identities_binds_neither(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $user = User::factory()->create(['phone' => null, 'google_id' => null]);
        $phone = '+201000000502';
        $this->fakePhoneFirebaseClaims(['phone_number' => $phone, 'sub' => 'firebase-uid-two']);
        $this->fakeGoogleToken(['sub' => 'google-sub-two']);

        $r = $this->bindRequest($user, [
            'phone' => $phone, 'password' => 'a-real-password', 'firebase_id_token' => 't',
            'id_token' => 'g',
        ]);

        $r->assertStatus(407);
        $fresh = $user->fresh();
        $this->assertNull($fresh->phone);
        $this->assertNull($fresh->google_id);
    }

    public function test_a_request_with_no_identity_asks_every_method_and_binds_nothing(): void
    {
        $user = User::factory()->create(['phone' => null, 'google_id' => null]);
        $spy = $this->registerSpy();

        $this->bindRequest($user, [])->assertOk();

        $this->assertSame(1, $spy->asked);
    }

    public function test_a_user_who_already_has_the_phone_binds_google_when_the_same_phone_rides_along(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $user = User::factory()->create(['phone' => '+201000000503', 'google_id' => null]);
        $this->fakePhoneFirebaseClaims(['phone_number' => '+201000000503', 'sub' => 'firebase-uid-three']);
        $this->fakeGoogleToken(['sub' => 'google-sub-three']);

        $this->bindRequest($user, ['phone' => '+201000000503', 'id_token' => 'g', 'google_id' => 'google-sub-three'])->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('+201000000503', $fresh->phone);
        $this->assertSame('google-sub-three', $fresh->google_id);
    }

    public function test_a_user_who_already_has_google_binds_the_phone_when_the_google_token_rides_along(): void
    {
        config(['app.google_client_id' => 'configured-for-this-test']);
        $user = User::factory()->create(['phone' => null, 'google_id' => 'google-sub-four']);
        $this->fakePhoneFirebaseClaims(['phone_number' => '+201000000504', 'sub' => 'firebase-uid-four']);
        $this->fakeGoogleToken(['sub' => 'google-sub-four']);

        $this->bindRequest($user, [
            'phone' => '+201000000504', 'password' => 'a-real-password', 'firebase_id_token' => 't',
            'id_token' => 'g', 'google_id' => 'google-sub-four',
        ])->assertOk();

        $this->assertSame('+201000000504', $user->fresh()->phone);
    }
}
