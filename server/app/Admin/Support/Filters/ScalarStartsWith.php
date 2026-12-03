<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\StartsWith;

/** Grid\Filter\StartsWith, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarStartsWith extends StartsWith
{
    use IgnoresArrayInput;
}
