<?php

namespace App\Support;

/**
 * What the log of a client may say about an exception it caught: the class and the code, never the message. LOG_LEVEL=error is every client's level, so a
 * line at `error` is written, read by the operators and shipped to third parties, and the message of an exception is where the values are: a QueryException
 * carries the SQL with the bound values put in, a failed SMTP login carries the account name, a refused database connection carries the user and the host.
 */
final class FailureForLog
{
    /** @return array{error: class-string<\Throwable>, code: int|string} */
    public static function of(\Throwable $e): array
    {
        return ['error' => $e::class, 'code' => $e->getCode()];
    }
}
