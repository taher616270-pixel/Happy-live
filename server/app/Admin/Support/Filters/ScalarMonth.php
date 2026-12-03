<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Month;

/** Grid\Filter\Month, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarMonth extends Month
{
    use IgnoresArrayInput;
}
