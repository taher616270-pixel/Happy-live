<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One way to sign in. The base's
 * login / recall-account / register routes ask AuthMethodRegistry for the method named in the request's `type` and never name
 * a method themselves, so a method that is not installed is simply not found.
 *
 * A method proves WHO the caller is and nothing more: opening the session (device and ban checks, the api token, is_logout) and
 * the reply are AccountSession's, shared by every method.
 */
interface LoginMethod
{
    /** the `type` the app sends: email_pass, phone_pass, phone_code, google, apple, huawei... */
    public function type(): string;

    /** the app_features slug of the extension that provides it; null = the base itself (never switched off) */
    public function feature(): ?string;

    /** @return array<string, mixed> validation rules of a login request of this type */
    public function loginRules(Request $request): array;

    /** @return array<string, mixed> validation rules of a register request of this type; [] when the method has none */
    public function registerRules(Request $request): array;

    /**
     * @param  array<string, mixed>  $fields  the validated fields plus is_multi / notification_id
     * @return User|JsonResponse the proven user, or the refusal to send back
     */
    public function authenticate(array $fields): User|JsonResponse;

    /** @return User|JsonResponse the account this method created, or the refusal; unsupported methods refuse */
    public function register(Request $request): User|JsonResponse;

    /** @return array<string, mixed> the verified identifiers (google_id / huawei_id / apple_id...) recall-account may restore an account by */
    public function recallIdentity(Request $request): array;

    /** @return array<string, mixed> what the app's client config (firebase-config) learns about this method */
    public function clientConfig(): array;
}
