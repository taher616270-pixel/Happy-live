<?php

namespace App\Support\Errors;

use Illuminate\Validation\ValidationException;

/**
 * The words of an exception that are safe to show the person who caused it: a plain \Exception thrown on purpose (its message is ours),
 * or a ValidationException (its first error). Any other throwable (a subclass such as a database or HTTP-client exception, a TypeError)
 * carries internals, so it answers null and the caller shows its generic message.
 */
final class SafeRefusal
{
    public static function message(\Throwable $e): ?string
    {
        if (get_class($e) === \Exception::class) {
            return $e->getMessage();
        }

        if ($e instanceof ValidationException) {
            foreach ($e->errors() as $messages) {
                foreach ((array) $messages as $message) {
                    return (string) $message;
                }
            }
        }

        return null;
    }
}
