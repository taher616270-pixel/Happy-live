<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Encore\Admin\Grid;
use WeakMap;

/**
 * The main "create" action of a table, in the one place every table of the panel has it: the toolbar row, at its end, beside the search and the filters
 * (resources/views/vendor/admin/grid/table.blade.php). A table whose create is a link to a form just keeps laravel-admin's create button, which the
 * toolbar draws there too; a table whose create opens a dialog or a drawer hands its button to `KitCreate::set($grid, $html)` instead of drawing it in
 * a row of its own. $html is markup the caller has already escaped.
 */
final class KitCreate
{
    /** @var WeakMap<Grid, string>|null */
    private static ?WeakMap $buttons = null;

    public static function set(Grid $grid, string $html): void
    {
        self::$buttons ??= new WeakMap();
        self::$buttons[$grid] = $html;
    }

    public static function get(Grid $grid): string
    {
        return self::$buttons[$grid] ?? '';
    }
}
