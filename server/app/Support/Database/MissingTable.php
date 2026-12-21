<?php

declare(strict_types=1);

namespace App\Support\Database;

use PDOException;
use Throwable;

/** Recognizes only MySQL/MariaDB missing-table errors (SQLSTATE 42S02 / 1146). */
final class MissingTable
{
    public static function matches(Throwable $exception, ?string $table = null): bool
    {
        for ($error = $exception; $error !== null; $error = $error->getPrevious()) {
            $info = $error instanceof PDOException ? $error->errorInfo : null;
            $state = (string) ($info[0] ?? $error->getCode());
            $driverCode = (int) ($info[1] ?? 0);

            if ($state !== '42S02' && $driverCode !== 1146) {
                continue;
            }

            return $table === null
                || str_contains(strtolower($error->getMessage()), strtolower($table));
        }

        return false;
    }
}
