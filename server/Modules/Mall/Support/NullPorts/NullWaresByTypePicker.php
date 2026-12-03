<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Encore\Admin\Grid\Selectable;
use Modules\Mall\Support\NullPorts\NullWare;

/** The by-kind product picker of a server without the bag: an empty list. */
final class NullWaresByTypePicker extends Selectable
{
    public $model = NullWare::class;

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
