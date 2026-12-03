<?php

namespace App\Support;

/**
 * Kept as a thin alias of App\Support\Ids so the existing call
 * sites keep working while they migrate; new code uses Ids directly. Removed once none is left.
 */
final class StrictId
{
    public static function parse(mixed $raw): ?int
    {
        return Ids::one($raw);
    }

    public static function isNone(mixed $raw): bool
    {
        return Ids::isNone($raw);
    }
}
