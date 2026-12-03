<?php

namespace Modules\PaymentGateways\Http\Controllers\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * What a money form of the country portal may tell the person: the wallet engine's own refusals (a plain RuntimeException, or one of
 * this feature's own exceptions, written in words and translated) and the form's validation message. Anything else is logged and
 * answered with the generic sentence: a QueryException carries the SQL and its bindings (and is a RuntimeException), a
 * ModelNotFoundException the model class.
 */
trait ToastsOnlySafeMessages
{
    private function safeToastMessage(\Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return (string) ($e->validator->errors()->first() ?: __('api_responses.something_went_wrong'));
        }
        if ($e::class === \RuntimeException::class || str_starts_with($e::class, 'Modules\\PaymentGateways\\Exceptions\\')) {
            return $e->getMessage();
        }
        \Log::error(static::class . ' failed', ['exception' => $e->getMessage()]);

        return __('api_responses.something_went_wrong');
    }
}
