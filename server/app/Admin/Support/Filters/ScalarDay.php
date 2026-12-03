<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Day;

/** Grid\Filter\Day, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarDay extends Day
{
    use IgnoresArrayInput;
}
