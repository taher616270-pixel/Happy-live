<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Gt;

/** Grid\Filter\Gt, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarGt extends Gt
{
    use IgnoresArrayInput;
}
