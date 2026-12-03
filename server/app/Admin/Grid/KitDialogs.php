<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Encore\Admin\Grid;
use WeakMap;

/**
 * The dialogs of a table (a modal the rows open, the one a create button opens): drawn inside the table's card, after the toolbar, by
 * resources/views/vendor/admin/grid/table.blade.php. A table that used `$grid->header(...)` for them got the engine's own wrapper around the markup
 * (`<div class="box-header with-border clearfix">`, an AdminLTE box part that draws an empty strip under the toolbar); this is the panel's way to hand
 * it dialogs with no wrapper. $html is markup the caller has already escaped.
 */
final class KitDialogs
{
    /** @var WeakMap<Grid, string>|null */
    private static ?WeakMap $html = null;

    public static function set(Grid $grid, string $html): void
    {
        self::$html ??= new WeakMap();
        self::$html[$grid] = (self::$html[$grid] ?? '') . $html;
    }

    public static function get(Grid $grid): string
    {
        return self::$html[$grid] ?? '';
    }
}
