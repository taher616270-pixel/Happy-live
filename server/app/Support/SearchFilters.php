<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * Slot `search.filter`: the empty place where a feature says "hide these people from this user's search". The base search asks
 * for the ids and leaves them out; it does not know which feature (a block list, a privacy setting) put them there, and a server
 * without that feature has no filter registered, so nobody is hidden.
 *
 * A filter is Closure(int $userId): array of user ids to leave out of the search results of $userId.
 */
final class SearchFilters
{
    /** @var array<string,Closure> owner => filter */
    private static array $filters = [];

    public static function register(string $owner, Closure $filter): void
    {
        self::$filters[$owner] = $filter;
    }

    /** @return list<int> every id any registered filter hides from $userId (a filter that cannot answer throws: the search fails closed, it never shows a blocked person by mistake) */
    public static function excludedUserIds(int $userId): array
    {
        $ids = [];
        foreach (self::$filters as $filter) {
            foreach ($filter($userId) as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /** test seam */
    public static function flush(): void
    {
        self::$filters = [];
    }
}
