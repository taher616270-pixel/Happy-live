<?php

namespace Modules\AdvancedLogin\Services;

use App\Exceptions\CValidationException;

/**
 * What the client is told when a sign-in step throws (#380). A deliberate refusal (a bare \Exception or a CValidationException with a
 * fixed, translated string) reaches the user verbatim; anything else (a QueryException, an SDK error) is logged and answered
 * generically, because its message can carry SQL or internals. get_class(), not instanceof, on purpose: only the exact \Exception
 * class the services throw for their own refusals is trusted, never a subclass.
 *
 * The sign-in add-ons (Huawei, Apple) answer through this; the phone and Google add-ons carry the same rule in their own classes.
 */
final class LoginRefusal
{
    public static function message(\Throwable $e, string $operation, array $context = []): string
    {
        if (get_class($e) === \Exception::class || $e instanceof CValidationException) {
            return $e->getMessage();
        }

        \Log::error($operation, array_merge(self::whatMayBeSaidOf($e), $context));

        return __('api_responses.something_went_wrong');
    }

    /**
     * What a log line says of an exception nobody threw on purpose: its class and its code, and of a database error the SQLSTATE and the
     * driver's error number. Never its message: the message of a QueryException is the SQL with its values (the email, the provider's id
     * of the person, the device token) and an SDK error can carry the request it sent.
     *
     * @return array<string, string|int>
     */
    public static function whatMayBeSaidOf(\Throwable $e): array
    {
        $said = ['class' => get_class($e), 'code' => (string) $e->getCode()];
        if ($e instanceof \Illuminate\Database\QueryException) {
            $said['sqlstate'] = (string) ($e->errorInfo[0] ?? '');
            $said['driver_code'] = (int) ($e->errorInfo[1] ?? 0);
        }

        return $said;
    }
}
