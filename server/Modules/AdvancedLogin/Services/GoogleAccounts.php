<?php

namespace Modules\AdvancedLogin\Services;

use App\Domain\Repositories\UserRepository;
use App\Domain\Services\AuthService;
use App\Exceptions\CValidationException;
use App\Models\User;

/**
 * Finding or creating the account of a verified Google identity. The session steps every sign-in shares (the device guard of a
 * NEW account, the avatar, the ban and api token) stay the base's: AuthService / AccountSession.
 */
class GoogleAccounts
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
    ) {
    }

    /** The account of a Google identity (moved here from the base's UserRepository). */
    public function findByGoogleId($googleId): ?User
    {
        return User::query()->whereNotNull('google_id')->where('google_id', $googleId)->first();
    }

    /** Does another account already hold this Google identity. */
    public function googleTakenByAnother($userId, $googleId): bool
    {
        return User::query()->where('google_id', $googleId)->where('id', '!=', $userId)->exists();
    }

    /** A deleted account of this verified Google identity, else of this verified email, to be restored by a sign-in (the identity wins over the address when they name two accounts). */
    public function trashedByEmailOrGoogle($email, $googleId): ?User
    {
        $byGoogle = User::onlyTrashed()->where('google_id', $googleId)->first();
        if ($byGoogle || $email === null || $email === '') {
            return $byGoogle;
        }

        return User::onlyTrashed()->where('email', $email)->first();
    }

    /**
     * @param  array<string, mixed>  $fields   what the app sent (name, iso, image ...)
     * @param  array<string, mixed>  $payload  the verified Google claims
     * @return array{0: User|\Illuminate\Http\JsonResponse}
     *
     * @throws \Throwable
     */
    public function findOrCreate(array $fields, array $payload): User|\Illuminate\Http\JsonResponse
    {
        $googleId = (string) $payload['sub'];

        // Google's own claim that it actually confirmed the address, not merely that the account was created with it. Without this,
        // an account created via a linked-but-unverified email could hand its spelling to whoever's lookups run on it below.
        $emailVerified = ($payload['email_verified'] ?? false) === true
            || ($payload['email_verified'] ?? null) === 'true';
        $verifiedEmail = $emailVerified ? ($payload['email'] ?? null) : null;

        $user = $this->findByGoogleId($googleId);
        if (! $user) {
            $trashed = $this->trashedByEmailOrGoogle($verifiedEmail, $googleId);
            if ($trashed) {
                // an account that already holds ANOTHER Google identity is not taken over by its email: refused BEFORE it is restored
                if ($trashed->google_id !== null && $trashed->google_id !== '' && (string) $trashed->google_id !== $googleId) {
                    throw new \Exception('you used this email before');
                }
                $user = $this->auth->restoreDeleted($trashed);
                // the identity the sign-in proved is stored once
                if ($user->google_id === null || $user->google_id === '') {
                    $user->google_id = $googleId;
                }
            } else {
                $user = $this->create($fields, $verifiedEmail, $googleId);
                if ($user instanceof \Illuminate\Http\JsonResponse) {
                    return $user;
                }
            }
        }
        $user->save();

        return $user;
    }

    /** @throws \Throwable */
    private function create(array $fields, ?string $verifiedEmail, string $googleId): User|\Illuminate\Http\JsonResponse
    {
        $email = $verifiedEmail ? User::query()->where('email', $verifiedEmail)->first() : null;
        if ($email) {
            return \App\Helpers\Common::apiResponse(false, 'you used this email before', [], 422);
        }

        $data = [
            'name' => $fields['name'] ?? null,
            'email' => $verifiedEmail,
            'google_id' => $googleId,
            'is_first_login' => 1,
            'status' => true,
        ];

        // the country of a new account: by the iso the client sent, else the placeholder country; none installed: nothing added
        $data = array_merge($data, \App\Support\UserPayload::extras(null, 'new_account_fields', ['iso' => $fields['iso'] ?? null, 'phone' => null, 'placeholder' => true, 'none' => null]));

        // The device account limit is checked BEFORE the new user is created.
        try {
            $deviceToken = $this->auth->guardNewAccountDevice();
            if ($deviceToken !== null) {
                $data['device_token'] = $deviceToken;
            }
        } catch (CValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            logger()->error('Technical error in device token history', LoginRefusal::whatMayBeSaidOf($e));
            throw new \Exception('Something went wrong');
        }

        $user = $this->users->create($data);

        try {
            // the picture the account brings is the profile feature's to keep (none installed: no picture)
            \App\Support\FeatureCalls::call('profile.store_avatar', null, $fields, $user);
        } catch (\Exception $e) {
            $isBusinessRule = $e->getMessage() === __('advanced_login::api_responses.gifImage');
            logger()->{$isBusinessRule ? 'info' : 'error'}('Failed to store user image', array_merge(
                ['user_id' => $user->id ?? null],
                LoginRefusal::whatMayBeSaidOf($e)
            ));
        }

        return $user;
    }
}
