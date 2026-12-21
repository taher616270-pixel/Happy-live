<?php

namespace Modules\GamesUtd\Support;

/**
 * What the code of a provider tells the catalogue: the codes of the closed providers (their games are not offered)
 * and the name an admin sees. Nothing registered = nothing closed and the plain label.
 */
final class ProviderStudios
{
    /** @var (callable():list<string>)|null */
    private static $closed = null;

    /** @var (callable(string):?string)|null */
    private static $label = null;

    /**
     * @param callable():list<string> $closedCodes
     * @param callable(string):?string $labelOf the label of a provider code, or null for a code it does not know
     */
    public static function register(callable $closedCodes, callable $labelOf): void
    {
        self::$closed = $closedCodes;
        self::$label = $labelOf;
    }

    /** @return list<string> */
    public static function closedCodes(): array
    {
        return self::$closed === null ? [] : (self::$closed)();
    }

    public static function label(?string $code): string
    {
        $label = $code === null || self::$label === null ? null : (self::$label)($code);

        return $label ?? __('Games studio');
    }
}
