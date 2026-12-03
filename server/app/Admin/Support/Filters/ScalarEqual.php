<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Equal;

/** Grid\Filter\Equal, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarEqual extends Equal
{
    use IgnoresArrayInput;
}
