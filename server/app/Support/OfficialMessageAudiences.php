<?php

declare(strict_types=1);

namespace App\Support;

/**
 * TRANSITIONAL. The registry of who a message of the Send page can address lives in the add-on that sends them. Features that still register their audience through this name (agencies, bd, family, vip)
 * keep working: the call goes to the add-on when it is there and is dropped when it is not (nothing sends messages, so nobody asks for an audience).
 * Remove this file when those features register through the add-on's hook themselves (feature-upgrade-backlog.md).
 */
final class OfficialMessageAudiences
{
    public const REACHES_NOBODY = [0];

    private const TARGET = 'Modules\CustomerService\Support\OfficialMessageAudiences';

    public static function __callStatic(string $method, array $arguments): mixed
    {
        if (! class_exists(self::TARGET)) {
            return null;
        }

        return (self::TARGET)::$method(...$arguments);
    }
}
