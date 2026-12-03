<?php

declare(strict_types=1);

namespace App\Admin\Grid;

use Encore\Admin\Grid\Displayers\AbstractDisplayer;

/**
 * `$grid->column(...)->trunc($chars = 60)` on the kit: a long text is cut at $chars characters and ends with an ellipsis, on one line - the table never
 * grows sideways because of it. The full text is on the record's own page. `->trunc(60, true)` keeps a link, an id or a path left-to-right.
 */
final class KitTrunc extends AbstractDisplayer
{
    public function display($chars = 60, $ltr = false)
    {
        return KitCell::trunc(is_scalar($this->value) ? (string) $this->value : '', (int) $chars, (bool) $ltr);
    }
}
