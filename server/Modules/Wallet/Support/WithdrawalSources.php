<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

/**
 * The registry of WithdrawalSource: 'agency' and 'bd' are registered by the agencies feature from its provider.
 *
 * A source with no registration is a feature that is not installed: get() answers null (the caller refuses the request) and
 * require() throws, because a withdrawal row that names a source nobody can settle must never be written or approved on the
 * quiet. A key is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly.
 */
final class WithdrawalSources
{
    /** @var array<string,array{owner:string,source:WithdrawalSource}> */
    private static array $sources = [];

    public static function register(WithdrawalSource $source, string $owner): void
    {
        $key = $source->key();

        if (isset(self::$sources[$key]) && self::$sources[$key]['owner'] !== $owner) {
            throw new \LogicException("withdrawal source '{$key}' is already registered by '" . self::$sources[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$key] = ['owner' => $owner, 'source' => $source];
    }

    public static function get(string $key): ?WithdrawalSource
    {
        return self::$sources[$key]['source'] ?? null;
    }

    public static function require(string $key): WithdrawalSource
    {
        return self::get($key) ?? throw new \LogicException("withdrawal source '{$key}' is not installed");
    }

    /** who registered what: for the tests */
    public static function registered(): array
    {
        return array_map(fn ($s) => $s['owner'], self::$sources);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$sources = [];
    }
}
