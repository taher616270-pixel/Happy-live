<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Year;

/** Grid\Filter\Year, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarYear extends Year
{
    use IgnoresArrayInput;
}
