<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The home tabs the app draws only when the server says so (no row = closed, on the app side). A feature that draws a tab opens it from
 * its provider, so the tab is open exactly while that feature is installed and a base alone answers every tab closed.
 */
final class HomeTabs
{
    /** @var array<string, true> */
    private static array $open = [];

    /**
     * The second argument is accepted for old callers and ignored: the answer holds only the tabs that were opened.
     */
    public static function open(string $tab, bool $feedsDiscover = false): void
    {
        self::$open[$tab] = true;
    }

    /**
     * What app-check answers for the tabs: every open tab. A tab nobody opened is not in the answer.
     *
     * @return array<string,true>
     */
    public static function answer(): array
    {
        return self::$open;
    }

    public static function isOpen(string $tab): bool
    {
        return isset(self::$open[$tab]);
    }

    public static function flush(): void
    {
        self::$open = [];
    }
}
