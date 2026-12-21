<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\LoginMethod;
use App\Helpers\Common;
use App\Models\User;
use App\Support\Account\DeletedAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Email + password: the one sign-in method the base itself carries (feature() is null, so no extension switch can close it).
 * Everything else is an extension that registers its own LoginMethod.
 *
 * Unknown email and wrong password answer the same refusal, and an unknown email still pays for one password hash check, so
 * neither the reply nor its timing says which emails have an account.
 */
final class EmailPasswordLogin implements LoginMethod
{
    /** a valid bcrypt hash of a random string: checked against when the email has no account */
    private const DUMMY_HASH = '$2y$12$oXi.EoI91WsMxCJWBTVkGeCxzWS8g5O5nMnpHjT5HeG1b9xae0sve';

    public function type(): string
    {
        return 'email_pass';
    }

    public function feature(): ?string
    {
        return null;
    }

    public function loginRules(Request $request): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'uid' => ['nullable'],
        ];
    }

    public function registerRules(Request $request): array
    {
        return [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function authenticate(array $fields): User|JsonResponse
    {
        [$user, $matches] = $this->proven($fields);

        if ($user === null || ! $matches) {
            return $this->refused();
        }

        // A deleted account whose password is right is told so, with the day it can still come back until (the app offers "restore");
        // once that day has passed it is exactly "no such account". Only the owner of the right password learns the account existed.
        if ($user->trashed()) {
            return DeletedAccount::isRestorable($user) ? $this->deletedReply($user) : $this->refused();
        }

        return $user;
    }

    /**
     * Brings a deleted account back for the person who proves it with the account's own email and password, inside the restore period.
     * Anything else (no account, wrong password, an account that is not deleted, a period that is over) is the ordinary failed sign-in.
     */
    public function restore(array $fields): User|JsonResponse
    {
        [$user, $matches] = $this->proven($fields);

        if ($user === null || ! $matches || ! $user->trashed() || ! DeletedAccount::isRestorable($user)) {
            return $this->refused();
        }

        try {
            $restored = $user->restore();
        } catch (\App\Support\Account\AccountForfeitRefused) {
            $restored = false;
        }
        if ($restored === false) {
            // the settling of the restore could not be recorded (or a listener halted it): the account stays deleted, the person is told to ask the support
            return Common::apiResponse(false, __('We cannot restore your account right now, please contact support.'), null, 422);
        }

        return $user;
    }

    /** @return array{0: ?User, 1: bool} the account of the email (deleted ones too) and whether the password is its own */
    private function proven(array $fields): array
    {
        $email = mb_strtolower(trim((string) ($fields['email'] ?? '')));
        $password = (string) ($fields['password'] ?? '');

        // Legacy accounts may contain mixed-case or surrounding whitespace from older builds.
        // Resolve the same normalized address the app sends; if duplicate legacy rows collide,
        // fail closed instead of signing into an arbitrary account.
        $matches = $email === ''
            ? collect()
            : User::withTrashed()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->limit(2)
                ->get();

        if ($matches->count() > 1) {
            \Log::warning('Email login refused: normalized email matches multiple user rows', [
                'email_hash' => hash('sha256', $email),
                'matched_rows' => $matches->count(),
            ]);
        }

        $user = $matches->count() === 1 ? $matches->first() : null;

        $stored = $user !== null && is_string($user->password) && $user->password !== '' ? $user->password : self::DUMMY_HASH;

        return [$user, Hash::check($password, $stored)];
    }

    private function refused(): JsonResponse
    {
        return Common::apiResponse(false, 'credentials does`t match', null, 422);
    }

    private function deletedReply(User $user): JsonResponse
    {
        $until = DeletedAccount::restoreUntil($user)->format('Y-m-d');

        return response()->json([
            'success' => false,
            'message' => __('Your account was deleted. You can restore it until :date.', ['date' => $until]),
            'data' => ['restore_until' => $until],
            'paginates' => null,
            'ok' => false,
            'code' => 'account_deleted',
            'restore_until' => $until,
        ], 403);
    }

    public function register(Request $request): User|JsonResponse
    {
        return Common::apiResponse(false, __('invalid login method'), null, 422);
    }

    public function recallIdentity(Request $request): array
    {
        return [];
    }

    public function clientConfig(): array
    {
        $mailReady = app(\App\Services\Mail\RuntimeMailer::class)->deliverable();

        return [
            'emailAuthEnabled' => true,
            // sign-up needs the mailbox unless the confirmation was switched off; the password reset always does
            'emailRegisterEnabled' => $mailReady || ! \App\Http\Controllers\Api\V1\EmailAuthController::verificationRequired(),
            'emailRecoveryEnabled' => $mailReady,
        ];
    }
}
