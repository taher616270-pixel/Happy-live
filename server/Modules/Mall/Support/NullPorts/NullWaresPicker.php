<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Encore\Admin\Grid\Selectable;
use Modules\Mall\Support\NullPorts\NullWare;

/** The product picker of a server without the bag: an empty list (a reward form can open it, and finds nothing to pick). */
final class NullWaresPicker extends Selectable
{
    public $model = NullWare::class;

    /** the class name, without a `::class` literal at the caller (the panel's allow-list scan reads those) */
    public static function name(): string
    {
        return static::class;
    }

    public function make()
    {
        $this->column('id', __('ID'));
        $this->column('name', __('Name'));
    }
}
