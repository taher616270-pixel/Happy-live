<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * What a dashboard card of a FEATURE may ask of the dashboard that is drawing it: narrow a query to the areas the signed-in
 * account may see (the owner: all; a scoped-portal account: its own). The feature never reads the account itself.
 */
final class DashboardCardScope
{
    /**
     * @param Closure(mixed, ?string): mixed $constrain
     * @param Closure(): ?array $parentIds
     */
    public function __construct(private readonly Closure $constrain, private readonly string $portal, private readonly ?Closure $parentIds = null)
    {
    }

    /**
     * The parent accounts the signed-in portal account owns (a root account: itself; an account above several roots: the roots of its areas), or null when
     * there is no parent filter. null is not []: [] means "owns none".
     *
     * @return list<int>|null
     */
    public function ownerParentIds(): ?array
    {
        return $this->parentIds === null ? null : ($this->parentIds)();
    }

    /** the query (Eloquent or query builder) narrowed to the account's areas, on `$column` of the table it reads */
    public function constrain($query, ?string $column = null)
    {
        return ($this->constrain)($query, $column);
    }

    /** the key of the dashboard: 'admin', or the key of a registered panel */
    public function portal(): string
    {
        return $this->portal;
    }
}
