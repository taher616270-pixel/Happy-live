<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Date;

/** Grid\Filter\Date, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarDate extends Date
{
    use IgnoresArrayInput;
}
