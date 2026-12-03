<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Ilike;

/** Grid\Filter\Ilike, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarIlike extends Ilike
{
    use IgnoresArrayInput;
}
