<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * A query on a table that does not exist on this server because the feature that owns it is not installed: every call chains, every
 * read answers "nothing" (an empty collection, null, 0, false, an empty page) and no SQL is ever sent. The gifts ports hand it out when
 * the gifts feature is off, so a caller that asks for the gift ledger or the gift catalogue gets an empty answer instead of a missing
 * table. Same idea as {@see \App\Support\NullRelations\NullRelation}, for a query that is not a relation.
 */
final class EmptyQuery
{
    public function __call(string $method, array $parameters): mixed
    {
        return match ($method) {
            'get', 'all', 'pluck', 'findMany', 'cursor', 'lazy', 'toBase' => new Collection(),
            'first', 'find', 'firstWhere', 'sole', 'value', 'latest', 'oldest', 'firstOrFail' => null,
            'count', 'sum', 'min', 'max', 'avg', 'average', 'delete', 'update', 'increment', 'decrement', 'insert', 'insertOrIgnore' => 0,
            'exists' => false,
            'doesntExist' => true,
            'toSql' => '',
            'getBindings' => [],
            'paginate', 'simplePaginate' => new LengthAwarePaginator([], 0, (int) ($parameters[0] ?? 15), (int) ($parameters[3] ?? 1)),
            default => $this,
        };
    }
}
