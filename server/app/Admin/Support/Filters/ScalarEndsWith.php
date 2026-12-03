<?php

namespace App\Admin\Support\Filters;

use Encore\Admin\Grid\Filter\EndsWith;

/** Grid\Filter\EndsWith, ignoring an array where it expects one value: see IgnoresArrayInput. */
class ScalarEndsWith extends EndsWith
{
    use IgnoresArrayInput;
}
