<?php

namespace App\Http\Controllers\Api\V1;


use App\Exceptions\CValidationException;
use App\Errors\AppError;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\Api\V1\MyDataResource;
use App\Models\DevicesTokenHistory;
use App\Models\User;
use App\Domain\Services\AuthService;
use App\Domain\Services\Auth\AccountSession;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AuthController extends Controller
{

    public function __construct(private AuthService $authService) {}

    public function register(RegisterRequest $request)
    {
        // The sign-up of the method named by `type` (an old app names none: the add-on that owns that case says which method is
        // its own). A method that is not installed, or switched off, is simply not found.
        $method = app(AuthMethodRegistry::class)->findForRequest($request->input('type'));
        if ($method === null) {
            return AppError::of('auth.invalid_login_method')->response();
        }

        $created = $method->register($request);
        if (! $created instanceof User) {
            return $created;
        }

        return app(AccountSession::class)->issue($created, $request, isNew: true);
    }

    public function login(LoginRequest $request)
    {
        $globalKeys = [
            'is_multi' => $request->input('is_multi', false),
            'notification_id' => $request->input('notification_id', null)
        ];

        // A registered sign-in method (email + password in the base, an extension's own) proves the identity; the session
        // and the reply are AccountSession's, the same for every method.
        $method = app(AuthMethodRegistry::class)->find((string) $request['type']);
        if ($method !== null) {
            // one transaction from the proof to the session: a refusal anywhere after a deleted account was restored puts it back as deleted
            \DB::beginTransaction();
            try {
                $proven = $method->authenticate(array_merge($globalKeys, $request->validated()));
                $reply = $proven instanceof User
                    ? app(AccountSession::class)->issue($proven, $request, isNew: (bool) $proven->wasRecentlyCreated)
                    : $proven;
                $reply->isSuccessful() ? \DB::commit() : \DB::rollBack();

                return $reply;
            } catch (\Throwable $e) {
                \DB::rollBack();
                throw $e;
            }
        }

        return AppError::of('auth.invalid_login_method')->response();
    }

    /**
     * POST auth/restore-account: a deleted account comes back, inside the restore period, for whoever proves it with its email and
     * password, and signs in with the same reply as a login. Outside the period, a wrong password or an email with no deleted
     * account all answer the ordinary failed sign-in, so the endpoint says nothing about which emails have an account.
     */
    public function restoreAccount(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
            'password' => ['required', 'string', 'max:255'],
            'notification_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'device_token' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return AppError::validation($validator);
        }

        $restored = app(\App\Services\Auth\EmailPasswordLogin::class)->restore($validator->validated());
        if (! $restored instanceof User) {
            return $restored;
        }

        return app(AccountSession::class)->issue($restored, $request);
    }

    /**
     * Restores a soft-deleted account. Unauthenticated by design (the caller
     * has no session yet), so the ONLY thing that may decide which account
     * comes back is a provider token verified right here - never a bare
     * email/google_id/huawei_id read from the body. Same verification calls
     * the matching login() branch uses, so a legitimate recall can never see
     * different behavior than a legitimate login.
     */
    public function recallAccount(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'type'            => ['sometimes', 'nullable', 'string', 'max:64'],
            'notification_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'device_token'    => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, $validator->errors()->first(), null, 422);
        }

        try {
            $fields = $this->verifiedRecallIdentity($request);
        } catch (\Throwable $exception) {
            if ($exception instanceof \App\Exceptions\UserBannedException) {
                return app(\App\Services\BanGuard::class)->loginRefusal($exception->ban);
            }
            // verifiedRecallIdentity()'s own throws are all fixed, safe
            // strings, but the Google/Huawei/Apple verification calls it
            // makes go through an external SDK (Google_Client::verifyIdToken(),
            // the Apple JWKS fetch+decode) that can throw its own,
            // internal-detail exception.
            $message = $this->authFailureMessage($exception, 'recallAccount identity verification failed');
            return Common::apiResponse(0, $message, null, 422);
        }

        try {
            [$user, $token] = $this->authService->recallAccount($fields);
        } catch (\Throwable $exception) {
            if ($exception instanceof \App\Exceptions\UserBannedException) {
                return app(\App\Services\BanGuard::class)->loginRefusal($exception->ban);
            }
            $message = $this->authFailureMessage($exception, 'recallAccount failed');
            return Common::apiResponse(0, $message, null, 422);
        }
        return app(AccountSession::class)->respond($user, $token);
    }

    /**
     * @return array<string, mixed>
     * @throws \Exception when the type is missing/unsupported or the token fails verification
     */
    protected function verifiedRecallIdentity(Request $request): array
    {
        // a registered sign-in method (an extension's own) verifies its token itself and says whose account it is
        $method = app(AuthMethodRegistry::class)->find((string) $request['type']);
        if ($method !== null) {
            $identity = $method->recallIdentity($request);
            if ($identity !== []) {
                return $identity;
            }
        }

        switch ($request['type']) {
            default:
                throw new \Exception(__('api_responses.validation_error'));
        }
    }

    /**
     * Every auth path below wraps AuthService and the OTP provider calls
     * in a catch that forwards $exception->getMessage() straight to the
     * client. Most of what those throw is a bare \Exception (or
     * CValidationException) with a fixed, safe, translated string - the
     * codebase's established deliberate-refusal pattern (see AuthService::
     * registration()'s 'already exists', loginWithPassword()'s "credentials
     * does`t match", etc.) - and MUST keep reaching the user verbatim, or a
     * real signup/login failure reason turns into a useless generic message.
     *
     * But every one of those methods also does real, uncaught DB writes
     * (createToken(), save(), the device/ban checks in rule()) and, for the
     * Google/Apple/Huawei paths, calls an external verification SDK -
     * exactly the class of exception a bare \Exception/CValidationException
     * check can still let through unsafely IF something further down throws
     * a QueryException or an SDK-internal error, since PHP's hierarchy would
     * make some of those extend Exception too. get_class() here (not
     * instanceof) is deliberate: it only trusts the exact \Exception class
     * AuthService actually throws for its own refusals, never a subclass
     * (QueryException, Google\Client's own exceptions, etc.).
     */
    private function authFailureMessage(\Throwable $e, string $operation, array $context = []): string
    {
        if (get_class($e) === \Exception::class || $e instanceof CValidationException) {
            return $e->getMessage();
        }

        \Log::error($operation, array_merge([
            'error' => $e->getMessage(),
            'class' => get_class($e),
        ], $context));

        return __('api_responses.something_went_wrong');
    }
}
