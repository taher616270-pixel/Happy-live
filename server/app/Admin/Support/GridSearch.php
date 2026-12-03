<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Grid;

/**
 * The search of a table that has no filters of its own: laravel-admin gives every grid an "ID" filter, which on its own is a Filters button that
 * opens one field. A table with nothing to filter by gets the panel's one search field over the columns that name a row, and no
 * Filters button. The bar itself is <x-panel.find>, drawn by resources/views/vendor/admin/grid/table.blade.php.
 */
final class GridSearch
{
    /**
     * @param list<string> $columns the columns the search looks in
     * @param bool $withFilters the grid says filters of its own that mean something (a date range, a state): the Filters button stays
     */
    public static function over(Grid $grid, array $columns, ?string $placeholder = null, bool $withFilters = false): void
    {
        if (! $withFilters) {
            $grid->disableFilter();
        }
        $grid->quickSearch(...$columns)->placeholder($placeholder ?? __('Search'));
    }
}
