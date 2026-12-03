<?php

declare(strict_types=1);

namespace Modules\Mall\Support;

use Illuminate\Support\Collection;

/**
 * What PackAccessService::checkPack() answers when nobody answers the packs query: a query that has no pack. The callers keep chaining it
 * (->where('is_used', 1)->exists(), ->first(), ->get()), and every chain ends empty. It never touches a table.
 */
final class NoPacksQuery
{
    /** @param array<int,mixed> $args */
    public function __call(string $method, array $args): self
    {
        return $this; // where / orWhere / with / orderBy ...: still no pack
    }

    public function exists(): bool
    {
        return false;
    }

    public function doesntExist(): bool
    {
        return true;
    }

    public function first(): mixed
    {
        return null;
    }

    public function count(): int
    {
        return 0;
    }

    public function value(string $column): mixed
    {
        return null;
    }

    public function get(): Collection
    {
        return new Collection();
    }

    public function pluck(string $column): Collection
    {
        return new Collection();
    }
}
