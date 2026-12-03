<?php

declare(strict_types=1);

namespace App\Domain\Services\Auth;

use App\Domain\Services\AuthService;
use App\Exceptions\UserBannedException;
use App\Helpers\Common;
use App\Models\User;
use App\Services\BanGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What every sign-in does once the identity is proven (phone + password, google, apple, huawei, recall-account, and any
 * login method added later: email + password, extensions). One place, so a method cannot drift from the others:
 *
 *   respond()  the tail: a blocked account is refused, the device is announced (accounts are never linked here: only POST /api/add-account links), the reply has one shape;
 *   issue()    the whole step for a method that has nothing of its own to catch: open the session (device + ban
 *              checks, api token, is_logout) and then respond().
 */
class AccountSession
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /** the reply of a successful sign-in*/
    public function respond(User $user, string $token): JsonResponse
    {
        if ((int) $user->status !== 1) {
            return Common::apiResponse(false, __('you are blocked'), [], 422);
        }

        $user->auth_token = $token;

        return Common::apiResponse(
            true,
            __('api_responses.logged'),
            [
                'id' => $user->id,
                ...\App\Support\Identity\FirstInfo::answer($user),
                'auth_token' => $user->auth_token,
            ]
        );
    }

    /** @return JsonResponse the reply, or the ban / failure refusal */
    public function issue(User $user, Request $request, bool $isNew = false): JsonResponse
    {
        try {
            $token = $this->auth->openSession($user, $request->all(), $isNew);
        } catch (UserBannedException $e) {
            return app(BanGuard::class)->loginRefusal($e->ban);
        } catch (\Throwable $e) {
            \Log::error('AccountSession::issue failed', \App\Support\FailureForLog::of($e));

            return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 422);
        }

        if ($isNew) {
            \App\Services\Notifications\Notifier::sendSafely('account_welcome', $user);
            \App\Services\Notifications\Notifier::sendSafely('admin_user_registered', 'admins', ['name' => (string) $user->name]);
        }

        return $this->respond($user, $token);
    }
}
