<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;

/**
 * Is this failure a deadlock the database rolled the whole transaction back for? Laravel hides it twice: a transaction nested in another one cannot be
 * retried by itself, so it rethrows the QueryException as a DeadlockException (the QueryException is its `previous`), and a catch-all above it can swallow
 * either. A lock wait timeout is NOT one: it has already waited fifty seconds, and running again would wait as long.
 */
final class DeadlockError
{
    public static function is(\Throwable $e): bool
    {
        for ($error = $e; $error !== null; $error = $error->getPrevious()) {
            if ($error instanceof DeadlockException) {
                return true;
            }
            if ($error instanceof QueryException && ((int) ($error->errorInfo[1] ?? 0) === 1213 || (string) ($error->errorInfo[0] ?? '') === '40001')) {
                return true;
            }
        }

        return false;
    }
}
