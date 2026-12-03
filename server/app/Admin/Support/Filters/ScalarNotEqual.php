<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\NotEqual;

/** Grid\Filter\NotEqual, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarNotEqual extends NotEqual
{
    use IgnoresArrayInput;
}
