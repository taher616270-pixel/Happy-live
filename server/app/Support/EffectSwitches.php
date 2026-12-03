<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The "close effect" switches of the app: each
 * switch is a column of user_settings that a FEATURE owns and registers (an animation, an entrance, an announcement),
 * so the base names none of them. A key nobody registered (the feature is not installed) is not in the answer and
 * cannot be flipped. A key is registered once: another owner taking it is a LogicException, the same owner again replaces quietly.
 */
final class EffectSwitches
{
    /** @var array<string,string> key => owner (also the user_settings column) */
    private static array $keys = [];

    public static function register(string $key, string $owner): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $key)) {
            throw new \InvalidArgumentException("not an effect switch: {$key}");
        }
        if (isset(self::$keys[$key]) && self::$keys[$key] !== $owner) {
            throw new \LogicException("effect switch '{$key}' is already registered by '" . self::$keys[$key] . "' (second registration by '{$owner}')");
        }
        self::$keys[$key] = $owner;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::$keys);
    }

    public static function has(string $key): bool
    {
        return isset(self::$keys[$key]);
    }

    /** every registered switch ON: what a new user's row, and a user without a row, carry @return array<string,int> */
    public static function defaults(): array
    {
        return array_fill_keys(array_keys(self::$keys), 1);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$keys = [];
    }
}
