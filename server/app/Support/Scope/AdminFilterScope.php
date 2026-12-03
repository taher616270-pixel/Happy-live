<?php

namespace App\Support\Scope;

/**
 * The scope of the owner's dashboard: the areas the admin's area filter leaves (AdminRecordScope::filteredScopedIds()), and no limit at all while
 * the filter is empty. It answers the two questions the shared dashboard endpoints (HomePortalTrait) ask of a scope, so the owner's
 * dashboard runs the same bodies as the other homes with only this scope different. The column the areas live in is the
 * AdminRecordScope's to name (territoryColumn()), never this class's.
 */
final class AdminFilterScope
{
    /** @return list<int> */
    public function areaIds(): array
    {
        return app(\App\Contracts\AdminRecordScope::class)->filteredScopedIds();
    }

    public function constrain($query, ?string $column = null)
    {
        $ids = $this->areaIds();

        if ($ids === []) {
            return $query;
        }

        $column ??= app(\App\Contracts\AdminRecordScope::class)->territoryColumn();

        // a server with no areas has no column to cut by: a restricted scope reaches nothing
        return $column === null ? $query->whereRaw('1 = 0') : $query->whereIn($column, $ids);
    }
}
