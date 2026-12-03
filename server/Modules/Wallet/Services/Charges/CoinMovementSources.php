<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Charges;

/**
 * The registry of CoinMovementSource, in registration order (equal timestamps keep that order in the feed, after the charge rows).
 * A key is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly.
 */
final class CoinMovementSources
{
    /** @var array<string,array{owner:string,source:CoinMovementSource}> */
    private static array $sources = [];

    public static function register(string $key, CoinMovementSource $source, string $owner): void
    {
        if (isset(self::$sources[$key]) && self::$sources[$key]['owner'] !== $owner) {
            throw new \LogicException("coin movement source '{$key}' is already registered by '" . self::$sources[$key]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$sources[$key] = ['owner' => $owner, 'source' => $source];
    }

    /** @return list<CoinMovementSource> */
    public static function all(): array
    {
        return array_values(array_map(fn ($s) => $s['source'], self::$sources));
    }

    /** tests only */
    public static function flush(): void
    {
        self::$sources = [];
    }
}
