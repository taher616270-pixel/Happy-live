<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\Like;

/** Grid\Filter\Like, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarLike extends Like
{
    use IgnoresArrayInput;
}
