<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Services\AuthService;
use App\Exceptions\CValidationException;
use App\Errors\AppError;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Mail\AuthCodeMail;
use App\Models\User;
use App\Domain\Services\Auth\AccountSession;
use App\Services\Auth\EmailCodes;
use App\Services\Mail\RuntimeMailer;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * Sign-up and password reset by email, in the base. Two steps each: a code goes to the mailbox, the code finishes the step.
 *
 * - The reply never says whether an email has an account: register and forgot answer the same either way (also with the
 *   confirmation switched off, where register creates the account without a session and the app signs in with /login).
 * - A code lives ten minutes and survives five wrong tries. On top of that, an email gets only FAILS_PER_HOUR wrong
 *   verify/reset tries an hour whatever the codes: guessing is capped at that many per hour, not five per code.
 * - Sending is capped per email (SENDS_PER_HOUR) and per source address across all emails (IP_SENDS_PER_HOUR), besides the
 *   route's own throttle.
 * - The confirmation of a new email is OFF by default; the setting `email_register_verification` = 1 turns it on, 0 lets an account be made
 *   without it (then the password reset still needs the mailbox).
 * - Without a mail server that really sends (the log driver sends nothing) the routes answer 503 "email not configured" rather than
 *   pretending to send; a send that fails answers 503 "email send failed" (see deliver()).
 * - Known trade-offs: the per-email limits mean anyone can use up a victim's sends or tries for that hour, so the cost to the
 *   victim is a delayed reset (the codes themselves cannot be guessed), not a takeover; and with the confirmation off, whoever
 *   registers an email first owns that account.
 */
class EmailAuthController extends Controller
{
    private const SENDS_PER_HOUR = 5;

    private const IP_SENDS_PER_HOUR = 20;

    private const FAILS_PER_HOUR = 10;

    private const SEND_DOWN_KEY = 'email-auth:send-down';

    private const SEND_DOWN_SECONDS = 60;

    public function __construct(
        private readonly EmailCodes $codes,
        private readonly RuntimeMailer $mailer,
        private readonly AuthService $auth,
        private readonly AccountSession $session,
    ) {
    }

    public static function verificationRequired(): bool
    {
        // off until the owner turns it on (Settings > Third Party > Email): a server with no mail server must still let people sign up
        return (string) (SettingsService::getSettingValue('email_register_verification') ?? '0') === '1';
    }

    /**
     * An address that is plain printable ASCII: no control characters (CRLF would add headers), no quoted or bracketed forms,
     * and nothing a utf8mb4_unicode_ci lookup would fold into another spelling (an accent, a fullwidth letter, a no-break space):
     * "victim@exámple.test" is the same row as "victim@example.test" to MySQL, and must never reach it.
     */
    public static function emailRules(): array
    {
        return ['required', 'string', 'max:255', 'email:rfc,strict', static function (string $attribute, mixed $value, \Closure $fail): void {
            // a closure, not not_regex: that rule's parameter list is split at the commas inside the pattern
            if (is_string($value) && preg_match('/[^\x21-\x7E]|["<>,;]/', $value) === 1) {   // not a string: the string rule already refuses it
                $fail(__('The :attribute must be a plain email address.', ['attribute' => $attribute]));
            }
        }];
    }

    /** the account of exactly this (normalised) address: the database folds spellings together, this does not */
    private function accountFor(string $email): ?User
    {
        $user = User::query()->where('email', $email)->first();

        return $user !== null && mb_strtolower((string) $user->email) === $email ? $user : null;
    }

    public function register(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'email' => self::emailRules(),
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        if ($v->fails()) {
            return AppError::validation($v->errors());
        }

        $email = EmailCodes::normalize((string) $request->input('email'));
        $name = $request->filled('name') ? (string) $request->input('name') : null;
        $password = (string) $request->input('password');

        if (self::verificationRequired() && ! $this->mailer->deliverable()) {
            return AppError::of('auth.email_not_configured')->response();
        }
        if (self::verificationRequired() && $this->sendingIsDown()) {
            return AppError::of('auth.email_send_failed')->response();
        }
        if ($this->tooManySends('register', $email, $this->senderKey($request))) {
            return AppError::of('common.throttled')->response();
        }

        // a request that names no usable device cannot make an account, whatever the email: say so now (the same refusal verify gives),
        // instead of the generic answer that hides whether the email exists and then makes nothing
        if (\App\Support\DeviceIds::fromRequest($request) === null && \App\Support\DeviceIds::registrationRequiresRealDeviceId()) {
            return Common::apiResponse(false, __('api_responses.device_id_unavailable'), null, 422);
        }

        $exists = User::query()->where('email', $email)->exists();
        // The password hash is the dominant cost of a new sign-up: pay it whether or not the email has an account, so the
        // time of the reply carries no more than the reply itself (the remaining insert is small next to a bcrypt).
        $passwordHash = Hash::make($password);

        if (! self::verificationRequired()) {
            if (! $exists) {
                try {
                    $this->auth->registerByEmail($email, $password, $name, false, false, false);
                } catch (\App\Exceptions\UserBannedException|CValidationException) {
                    // refused for the same reasons /login would: the reply stays the same either way
                } catch (\Throwable $e) {
                    \Log::error('registerByEmail failed', \App\Support\FailureForLog::of($e));
                }
            }

            return Common::apiResponse(true, __('registered if the email can be registered; sign in with it'));
        }

        if (! $exists && ! $this->deliver($email, EmailCodes::PURPOSE_REGISTER, ['name' => $name, 'password_hash' => $passwordHash])) {
            return AppError::of('auth.email_send_failed')->response();
        }

        return Common::apiResponse(true, __('a code was sent if the email can be registered'));
    }

    public function verify(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'email' => self::emailRules(),
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);
        if ($v->fails()) {
            return AppError::validation($v->errors());
        }

        $email = EmailCodes::normalize((string) $request->input('email'));
        if ($this->lockedOut('register', $email)) {
            return AppError::of('common.throttled')->response();
        }

        $row = $this->codes->verify($email, EmailCodes::PURPOSE_REGISTER, (string) $request->input('code'));
        if ($row === null || User::query()->where('email', $email)->exists() || ! is_string($row['payload']['password_hash'] ?? null)) {
            if ($row !== null) {
                $this->codes->consume($row['id']);
            }
            $this->failed('register', $email);

            return AppError::of('auth.invalid_code')->response();
        }

        $hash = (string) $row['payload']['password_hash'];
        // The newest code wins over older ones, so whoever registered last holds the live code. The password typed here must be
        // the one that code was issued with: otherwise a second sign-up for the same email would hand its password to the first.
        if (! Hash::check((string) $request->input('password'), $hash)) {
            $this->failed('register', $email);

            return AppError::of('auth.invalid_code')->response();
        }
        $name = $row['payload']['name'] ?? null;
        // claim the code BEFORE creating anything: a second request with the same right code finds it taken
        if (! $this->codes->consume($row['id'])) {
            $this->failed('register', $email);

            return AppError::of('auth.invalid_code')->response();
        }

        $response = $this->createAndRespond($email, $hash, $name);
        if ($response->getStatusCode() === 200) {
            RateLimiter::clear($this->failKey('register', $email));
        }

        return $response;
    }

    public function forgot(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), ['email' => self::emailRules()]);
        if ($v->fails()) {
            return AppError::validation($v->errors());
        }
        if (! $this->mailer->deliverable()) {
            return AppError::of('auth.email_not_configured')->response();
        }
        if ($this->sendingIsDown()) {
            return AppError::of('auth.email_send_failed')->response();
        }

        $email = EmailCodes::normalize((string) $request->input('email'));
        if ($this->tooManySends('reset', $email, $this->senderKey($request))) {
            return AppError::of('common.throttled')->response();
        }

        if ($this->accountFor($email) !== null && ! $this->deliver($email, EmailCodes::PURPOSE_RESET)) {
            return AppError::of('auth.email_send_failed')->response();
        }

        return Common::apiResponse(true, __('a code was sent if the email has an account'));
    }

    public function reset(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'email' => self::emailRules(),
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);
        if ($v->fails()) {
            return AppError::validation($v->errors());
        }

        $email = EmailCodes::normalize((string) $request->input('email'));
        if ($this->lockedOut('reset', $email)) {
            return AppError::of('common.throttled')->response();
        }

        $row = $this->codes->verify($email, EmailCodes::PURPOSE_RESET, (string) $request->input('code'));
        $user = $row === null ? null : $this->accountFor($email);
        if ($row === null || $user === null) {
            $this->failed('reset', $email);

            return AppError::of('auth.invalid_code')->response();
        }

        // claim the code first: of two requests with the same right code only one changes the password
        if (! $this->codes->consume($row['id'])) {
            $this->failed('reset', $email);

            return AppError::of('auth.invalid_code')->response();
        }

        $user->password = (string) $request->input('password');
        $user->email_verified_at = $user->email_verified_at ?? now();
        $user->save();
        $user->tokens()->delete();   // every session signed in with the old password ends
        \App\Services\Notifications\Notifier::sendSafely('password_changed', $user);
        RateLimiter::clear($this->failKey('reset', $email));

        return Common::apiResponse(true, __('password changed'));
    }

    /**
     * The code is issued and its mail sent before the reply, so a mail server that fails is told to the person waiting for the code
     * (false: a clear error and a retry, never a screen that waits for a code that will not come). A failure also marks the sending
     * down for a minute, and every request in that minute answers the same refusal at once: an outage then says nothing about which
     * emails have an account (only the first failing request, per minute, differs from the rest).
     *
     * @param array<string, mixed>|null $payload
     */
    private function deliver(string $email, string $purpose, ?array $payload = null): bool
    {
        try {
            $code = $this->codes->issue($email, $purpose, $payload);
            $this->mailer->send($email, new AuthCodeMail($code, $purpose, EmailCodes::TTL_MINUTES));
        } catch (\Throwable $e) {
            \Log::error('account email not sent', \App\Support\FailureForLog::of($e));
            Cache::put(self::SEND_DOWN_KEY, true, self::SEND_DOWN_SECONDS);

            return false;
        }

        return true;
    }

    private function sendingIsDown(): bool
    {
        return Cache::has(self::SEND_DOWN_KEY);
    }

    private function createAndRespond(string $email, string $passwordHash, ?string $name): JsonResponse
    {
        try {
            [$user, $token] = $this->auth->registerByEmail($email, $passwordHash, $name, true, true);
        } catch (\App\Exceptions\UserBannedException $e) {
            return app(\App\Services\BanGuard::class)->loginRefusal($e->ban);
        } catch (CValidationException $e) {
            return Common::apiResponse(false, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            \Log::error('registerByEmail failed', \App\Support\FailureForLog::of($e));

            return AppError::of('common.server_error', [], 422)->response();
        }

        return $this->session->respond($user, (string) $token);
    }

    /** a send is counted per email and per source address (all emails together); true when either is used up */
    /**
     * Who the send cap counts: the device the app names, when it names one.
     * Behind the deploy proxy every visitor arrives from the proxy's own
     * address, so counting the request IP alone made twenty sign-ups an
     * hour the cap for everybody together and new accounts were refused
     * with no message the app could show. The per-email cap is unchanged.
     */
    private function senderKey(Request $request): string
    {
        $device = $request->header('X-Device-Token');
        if (is_string($device) && trim($device) !== '') {
            return 'device:' . trim($device);
        }
        $device = $request->input('device_token');
        if (is_string($device) && trim($device) !== '') {
            return 'device:' . trim($device);
        }

        return (string) $request->ip();
    }

    private function tooManySends(string $purpose, string $email, string $ip): bool
    {
        $emailKey = 'email-auth:' . $purpose . ':' . sha1($email);
        $ipKey = 'email-auth-ip:' . sha1($ip);
        if (RateLimiter::tooManyAttempts($emailKey, self::SENDS_PER_HOUR) || RateLimiter::tooManyAttempts($ipKey, self::IP_SENDS_PER_HOUR)) {
            return true;
        }
        RateLimiter::hit($emailKey, 3600);
        RateLimiter::hit($ipKey, 3600);

        return false;
    }

    private function failKey(string $purpose, string $email): string
    {
        return 'email-auth-fail:' . $purpose . ':' . sha1($email);
    }

    private function lockedOut(string $purpose, string $email): bool
    {
        return RateLimiter::tooManyAttempts($this->failKey($purpose, $email), self::FAILS_PER_HOUR);
    }

    private function failed(string $purpose, string $email): void
    {
        RateLimiter::hit($this->failKey($purpose, $email), 3600);
    }
}
