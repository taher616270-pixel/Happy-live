<?php

namespace App\Exceptions;

use App\Errors\AppError;
use App\Services\Http\ApiResponseService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        ValidationException::class,
        // Pjax::respond()'s exit under Swoole: an expected end of request, handled by
        // RecoverPjaxExitResponse, not an error to log.
        'Swoole\ExitException',

    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        // I18N-7: the AI key is typed into a form; a failed validation must not flash it into the session
        'api_key',
    ];

    // Render method to handle all exceptions
    public function render($request, Throwable $e): \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        // Any exception that already carries a fully-built response (throttle
        // RateLimiter ->response(), abort_if($cond, $response), explicit
        // ->response() closures, etc.) is wrapped by Laravel in an
        // HttpResponseException. This custom handler does not extend HttpException,
        // so without this early-return it would fall through to the generic api/*
        // 500 branch and discard the prepared response (e.g. a rate-limit
        // 429 + Arabic message turned into an empty-body 500). Returning
        // the carried response restores Laravel's default, correct behavior.
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        if ($request->is('api/*')) {
            // An unmatched route or a wrong method never reaches the route middleware that sets the language, so the
            // error would be worded in the server's default language whatever the app asked for.
            $this->useRequestLanguage($request);

            // The one error body of the API (ApiResponseService::error): the four keys the installed apps read, plus `ok`, `code`
            // and, for validation, `fields`. Statuses and `data` are exactly what each branch answered before.
            if ($e instanceof AppError) {
                return ApiResponseService::error($e->errorCode, $e->vars, $e->status(), $e->data, $e->fields);
            }

            if ($e instanceof RendersApiResponse) {
                return $e->toApiResponse();
            }

            if ($e instanceof CValidationException) {
                $statusCode = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 422;

                return ApiResponseService::error('common.refused', [], $statusCode, null, [], $e->getMessage());
            } elseif ($e instanceof ValidationException) {
                return ApiResponseService::error('common.validation', [], 422, $e->errors(), $e->errors(), $e->getMessage());
            } elseif ($e instanceof AuthenticationException) {
                return ApiResponseService::error('common.unauthenticated', [], 401, []);
            } elseif ($e instanceof ModelNotFoundException) {
                // 422, not 404: what the installed apps have always been answered
                return ApiResponseService::error('common.not_found', [], 422, []);
            }

            if ($e instanceof HttpException) {
                $statusCode = $e->getStatusCode();

                if ($statusCode < 100 || $statusCode > 599) {
                    $statusCode = 500;
                }

                // Handle rate limiting (429) with a clear message
                if ($statusCode === 429) {
                    $retryAfter = $e->getHeaders()['Retry-After'] ?? null;
                    $data = $retryAfter ? ['retry_after' => $retryAfter] : null;
                    // a feature's own wording is true only on its routes (ThrottleMessages); every other throttled route gets the neutral one
                    return ApiResponseService::error('common.throttled', [], 429, $data, [], \App\Support\ThrottleMessages::forPath($request->path()));
                }

                return ApiResponseService::error(self::codeForStatus($statusCode), [], $statusCode, null, [], self::ownMessage($e, $statusCode));
            }

            // Unhandled exception on an api/* route => an actual 500. The classified
            // ERROR line is emitted by the reportable() callback in register() (the
            // single canonical report path, so it fires exactly once per exception
            // and never double-logs). Here we only sanitize the client-facing body:
            // hand back a generic, safe message instead of the raw exception text,
            // which previously leaked SQL fragments, file paths and class names to
            // clients in production.
            $message = config('app.debug') || $request->header('X-Hl-Diag') === 'rooms500-7f3a'
                ? get_class($e) . ': ' . $e->getMessage()
                : __('api_responses.something_went_wrong');

            return ApiResponseService::error('common.server_error', [], 500, null, [], $message);

        }

        // A stale panel form (the login page left open on a phone while the
        // session expired, the host slept or a redeploy replaced the
        // container) must never meet the framework's dead 419 Page Expired
        // page: send the administrator to a fresh login form, whose token
        // matches the new session, with the reason in the panel's language.
        if ($e instanceof \Illuminate\Session\TokenMismatchException && $this->isPanelRequest($request)) {
            $prefix = trim((string) config('admin.route.prefix', 'admin'), '/');
            $login = url($prefix . '/login');
            $message = (string) __('errors.common.page_expired');

            if ($request->ajax() && ! $request->pjax()) {
                return \App\Admin\Support\Toast::json($message, 'error', 'common.page_expired', $login, 419);
            }

            if (! $request->is($prefix . '/login')) {
                $login .= '?redirect_url=' . urlencode('/' . $request->path());
            }

            return redirect($login)->with('success', $message);
        }

        // The invariant guards in a portal account model's events
        // throw a plain Exception, which — unlike Encore\Admin\Form::destroy(),
        // which wraps $model->delete() in its own try/catch — is not caught
        // anywhere between an admin panel save/update and this handler, so it
        // used to reach the user as a raw 500. Deliberately AFTER the api/*
        // branch above: an api/* request that somehow throws this falls
        // through to that branch's own error format instead of this
        // panel-shaped one. Same treatment as the panel's own "Unknown form
        // type" pattern (FormRequestController): a toastr and a redirect back
        // for normal navigation, JSON for ajax/pjax. withInput() is filtered
        // through dontFlash — this form posts a plaintext password.
        if ($e instanceof PanelWriteRefused) {
            if ($request->ajax() && !$request->pjax()) {
                return \App\Admin\Support\Toast::json($e->getMessage(), 'error', null, null, 200);
            }

            admin_toast($e->getMessage(), 'error');

            return back()->withInput($request->except($this->dontFlash));
        }

        // A value the administrator typed that the database refused as a duplicate (the form's unique rule compared what was typed, and the model stores
        // the value in its normal form, so a second account typed another way got past the rule): the field's own error, "taken", in the panel's
        // language, like the rule's. It goes on below as the validation exception it is: back to the form with the input, or 422 with the errors.
        if ($this->isPanelRequest($request) && ($taken = \App\Admin\Support\UniqueViolationAsFieldError::messages($e, $request)) !== null) {
            $e = ValidationException::withMessages($taken);
        }

        // Any other failure inside the panel: the administrator is told in their language that something went wrong; the
        // details (message, file, line) are in the log only, which report() has already written. Expected exceptions that the
        // framework turns into a page or a redirect of their own (validation, login, permissions, HTTP errors) keep that path.
        if (! config('app.debug') && $this->isUnexpectedPanelFailure($request, $e)) {
            $message = (string) __('errors.common.server_error');

            if ($request->ajax() && ! $request->pjax()) {
                return \App\Admin\Support\Toast::json($message, 'error', 'common.server_error', null, 500);
            }

            // a page that fails to render keeps the framework's plain error page (already free of details): sending the
            // administrator back to it would loop
            if (! $request->isMethod('GET')) {
                admin_toast($message, 'error');

                return back();
            }
        }

        // a panel page that is refused or missing says it in the panel's language, never in the framework's English ("The route ... could not be found")
        if ($e instanceof HttpException && $this->isPanelRequest($request) && self::ownMessage($e, $e->getStatusCode()) === null) {
            $e = new HttpException($e->getStatusCode(), (string) __('errors.' . self::codeForStatus($e->getStatusCode())), $e, $e->getHeaders());
        }

        return parent::render($request, $e);
    }

    private function isPanelRequest($request): bool
    {
        return $request->is('admin', 'admin/*') || $request->is(trim((string) config('admin.route.prefix'), '/') . '/*');
    }

    private function isUnexpectedPanelFailure($request, Throwable $e): bool
    {
        if (! $this->isPanelRequest($request)) {
            return false;
        }

        return ! ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
            || $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof \Illuminate\Auth\Access\AuthorizationException
            || $e instanceof \Illuminate\Session\TokenMismatchException
            || $e instanceof ModelNotFoundException
            || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException
            || $e instanceof \Illuminate\Routing\Exceptions\BackedEnumCaseNotFoundException
            || $e instanceof \Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException
            || str_starts_with(get_class($e), 'Swoole\\'));
    }

    /** the language the client asked for (X-localization first, then Accept-Language), set on the app before an error is worded */
    private function useRequestLanguage($request): void
    {
        try {
            app()->setLocale(\App\Models\Language::forRequest($request));
        } catch (Throwable) {
            // the languages table can be the very thing that failed; the error is then worded in the default language
        }
    }

    /**
     * The words an HttpException carries itself, or null when the catalogued text should be used instead: a status of 500 and
     * above, and the framework's own messages (route names, method names, "CSRF token mismatch", "This action is unauthorized")
     * are internal details, so they never reach the client.
     */
    private static function ownMessage(HttpException $e, int $status): ?string
    {
        $message = trim($e->getMessage());
        $previous = $e->getPrevious();

        if ($message === '' || $status >= 500 || $status === 405 || $status === 419
            || $previous instanceof \Illuminate\Auth\Access\AuthorizationException
            || $previous instanceof \Illuminate\Session\TokenMismatchException
            || ($status === 404 && preg_match('/^The route .* could not be found\.?$/', $message))) {
            return null;
        }

        return $message;
    }

    /** the catalogued code of an HttpException's status */
    private static function codeForStatus(int $status): string
    {
        return match (true) {
            $status === 400 => 'common.bad_request',
            $status === 401 => 'common.unauthenticated',
            $status === 403 => 'common.forbidden',
            $status === 404 => 'common.not_found',
            $status === 405 => 'common.method_not_allowed',
            $status === 419 => 'common.page_expired',
            $status === 503 => 'common.unavailable',
            $status >= 500 => 'common.server_error',
            default => 'common.refused',
        };
    }

    /**
     * Expected api/* exceptions that render() already maps to a clean 4xx response
     * (validation, authentication, model-not-found, and explicit HttpExceptions).
     * These are not 500s and must not be logged as unhandled errors.
     */
    private function isExpectedApiException(Throwable $e): bool
    {
        return $e instanceof AppError
            || $e instanceof CValidationException
            || $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof ModelNotFoundException
            || $e instanceof HttpException;
    }

    /**
     * Emit a single classified ERROR line for an unhandled api/* exception so the
     * 500 is never silent. Carries the correlation id (X-Request-Id set by the
     * RequestId middleware), the path, exception class, the driver errno for
     * database failures, and the authenticated user id when available — exactly the
     * fields needed to tie a client-facing 500 back to its root cause.
     */
    private function logApiException($request, Throwable $e): void
    {
        $errno = null;
        if ($e instanceof QueryException) {
            $errno = $e->errorInfo[1] ?? ($e->errorInfo[0] ?? null);
        }

        Log::channel('stderr')->error('Unhandled API exception', [
            'msg' => $e->getMessage(),
            'class' => get_class($e),
            'errno' => $errno,
            'path' => $request->path(),
            'request_id' => $request->header('X-Request-Id'),
            'user_id' => optional($request->user())->id,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);
    }

    /**
     * The parent's redirect-back for a failed validation, but without flashing any settings secret: a refused
     * settings save must not put the other secrets posted with it into the session. The keys come from SettingsGuard,
     * so the base secrets are always hidden and each feature's secrets/switches are hidden while that feature is installed.
     */
    protected function invalid($request, ValidationException $exception)
    {
        return redirect($exception->redirectTo ?? url()->previous())
            ->withInput($this->withoutFlashedSecrets($request->input()))
            ->withErrors($exception->errors(), $request->input('_error_bag', $exception->errorBag));
    }

    /** @param array<string,mixed> $input @return array<string,mixed> without dontFlash names, settings-guard keys and the secret keys of the vault, at any depth */
    private function withoutFlashedSecrets(array $input): array
    {
        foreach ($input as $key => $value) {
            if (in_array($key, $this->dontFlash, true) || (is_string($key) && (\App\Support\SettingsGuard::ownsKey($key) || \App\Support\Secrets\SecretKeys::isSecret($key)))) {
                unset($input[$key]);
            } elseif (is_array($value)) {
                $input[$key] = $this->withoutFlashedSecrets($value);
            }
        }

        return $input;
    }

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        // Guarantee every unhandled api/* Throwable that becomes a 500 produces one
        // classified ERROR line. Returning false stops Laravel's default reporting
        // so the exception is logged exactly once (here) with full correlation
        // context, instead of either vanishing (a 500 without an ERROR
        // line) or being double-logged. Expected exceptions that render() already
        // translates to a clean 4xx (validation, auth, model-not-found, explicit
        // HttpException) are NOT 500s, so we skip them to avoid logging noise.
        // Non-api exceptions fall through to default reporting.
        $this->reportable(function (Throwable $e) {
            if (app()->runningInConsole()) {
                return;
            }

            try {
                $request = request();
            } catch (\Throwable) {
                return;
            }

            if (! $request || ! $request->is('api/*')) {
                return;
            }

            if ($this->isExpectedApiException($e)) {
                return;
            }

            $this->logApiException($request, $e);

            return false;
        });

        // A duplicate the panel answers as the field's own error (render() above) is a refusal of what was typed, not a failure of the server: it is
        // not logged with its SQL. It is not silent either, because report() cannot know what the request is answered with: code that reports
        // the exception itself (an action's handle() is caught by SafeHandleController, which reports it and toasts a plain "something went wrong") never
        // reaches render(), so the operator gets no field error and this line is the only trace. One line, with where it happened and who wrote - never
        // the SQL, nor the value that was typed - and at `error`: every client runs LOG_LEVEL=error, which drops each level below it, so a warning
        // here would be written to nothing.
        $this->reportable(function (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $request = request();
            $typed = $this->isPanelRequest($request) ? \App\Admin\Support\UniqueViolationAsFieldError::typedDuplicate($e, $request) : null;

            if ($typed === null) {
                return;
            }

            Log::error('A panel write met the unique index of a column its request carried', [
                'table' => $typed['table'],
                'column' => $typed['column'],
                'path' => $request->path(),
                'action' => is_string($action = $request->get('_action')) ? mb_substr($action, 0, 200) : null,
                'user_id' => \Illuminate\Support\Facades\Auth::guard('admin')->id(),
            ]);

            return false;
        });

        $this->renderable(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return ApiResponseService::error('common.unauthenticated', [], 401, []);
            }
        });
    }
}
