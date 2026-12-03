<?php

namespace App\Providers;

use App\Admin\Support\GridSortGuard;
use Encore\Admin\Grid\Filter;
use Illuminate\Support\ServiceProvider;

/**
 * Hooks every laravel-admin Grid - admin panel and every portal - so the
 * `_sort` request parameter can never reach setSort()'s raw ORDER BY builders.
 * Grid::init callbacks are static, so this registers once per process (Octane
 * workers included) rather than once per request.
 *
 * See App\Admin\Support\GridSortGuard.
 *
 * It also swaps the grid filters that compare a column with ONE value for subclasses that ignore an array (`?id[]=5` was a 500 on every
 * grid: the vendor filter hands the array to a where clause and to its own view). See App\Admin\Support\Filters\IgnoresArrayInput.
 */
class AdminGridServiceProvider extends ServiceProvider
{
    private static bool $registered = false;

    public function boot(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        GridSortGuard::register();

        // Export is closed on every grid (button and request) unless the page asks for it: $grid->disableExport(false). See App\Admin\Support\GridExport.
        \App\Admin\Support\GridExport::register();

        // No grid of the panel opens with a filter on its own id: the id box repeated the search field on every page. A grid says the filters
        // that mean something for its rows, and a grid that says none shows no Filters button at all (grid/table.blade.php draws the button
        // only when a filter reported itself).
        \Encore\Admin\Grid::init(fn (\Encore\Admin\Grid $grid) => $grid->getFilter()->disableIdFilter());

        foreach ([
            'equal' => \App\Admin\Support\Filters\ScalarEqual::class,
            'notEqual' => \App\Admin\Support\Filters\ScalarNotEqual::class,
            'ilike' => \App\Admin\Support\Filters\ScalarIlike::class,
            'like' => \App\Admin\Support\Filters\ScalarLike::class,
            'contains' => \App\Admin\Support\Filters\ScalarLike::class,
            'gt' => \App\Admin\Support\Filters\ScalarGt::class,
            'lt' => \App\Admin\Support\Filters\ScalarLt::class,
            'date' => \App\Admin\Support\Filters\ScalarDate::class,
            'day' => \App\Admin\Support\Filters\ScalarDay::class,
            'month' => \App\Admin\Support\Filters\ScalarMonth::class,
            'year' => \App\Admin\Support\Filters\ScalarYear::class,
            'startsWith' => \App\Admin\Support\Filters\ScalarStartsWith::class,
            'endsWith' => \App\Admin\Support\Filters\ScalarEndsWith::class,
            'where' => \App\Admin\Support\Filters\ScalarWhere::class,
        ] as $name => $class) {
            Filter::extend($name, $class);
        }
    }
}
