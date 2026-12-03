<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Lt;

/** Grid\Filter\Lt, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarLt extends Lt
{
    use IgnoresArrayInput;
}
