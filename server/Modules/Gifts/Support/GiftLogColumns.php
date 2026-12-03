<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

/**
 * The columns other features add to the gift log table of a profile (the place a gift was sent at, in the feature's own words). The
 * gifts draw the table; a place feature registers its column from its own provider and the table shows it only while that feature is
 * installed:
 *
 *   GiftLogColumns::register('venue', [
 *       'label' => fn (): string => __('venue'),
 *       'relation' => 'venue', 'with' => 'venue:id,name,cover',   // the relation the column reads, and how the page loads it (optional)
 *       'cell' => fn (object $log, \Closure $cell, string $context, string $portalPrefix): mixed => ...,   // '' or null = nothing to show
 *   ]);
 *
 * `$cell` is the table's avatar-and-name cell (href, image, name, sub-line); `$context` is 'admin' or 'portal' (the profile pages of the
 * panel and of the position portals), `$portalPrefix` the portal's url prefix (empty in the panel).
 */
final class GiftLogColumns
{
    /** @var array<string, array> */
    private static array $columns = [];

    public static function register(string $key, array $definition): void
    {
        self::$columns[$key] = $definition;
    }

    /** @return array<string, array> */
    public static function all(): array
    {
        return self::$columns;
    }

    /** the relations the registered columns read, for `with()` */
    public static function relations(): array
    {
        return array_values(array_filter(array_map(fn (array $c) => $c['with'] ?? null, self::$columns)));
    }

    /** the plain names of those relations (for the places that load a known relation by name) */
    public static function relationNames(): array
    {
        return array_values(array_filter(array_map(fn (array $c) => $c['relation'] ?? null, self::$columns)));
    }

    public static function flush(): void
    {
        self::$columns = [];
    }
}
