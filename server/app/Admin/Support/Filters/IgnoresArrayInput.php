<?php

namespace App\Admin\Support\Filters;

use App\Admin\Support\GridFilterInput;
use Illuminate\Support\Arr;

/**
 * A grid filter that compares a column with ONE value (equal, like, gt, date ...) is handed whatever the query string holds under its
 * name: `?id[]=5` and `?id[0][x]=1` arrive as arrays. The vendor filters pass the array to a where clause and, after the grid is built, the
 * filter's own view prints it (`value="{{ request($name, $value) }}"`): htmlspecialchars(array) is a 500 on every grid of every portal.
 *
 * The one place every grid shares is the filter class itself (Grid\Filter::$supports, replaced in AdminGridServiceProvider), so a filter
 * that expects a scalar and gets an array IGNORES it, exactly as it ignores a missing value, and takes it out of the request so the view
 * draws an empty box. The grid answers 200 with its unfiltered rows - never a 500, and never a narrowed result the user did not ask for.
 */
trait IgnoresArrayInput
{
    public function condition($inputs)
    {
        $value = Arr::get($inputs, $this->column);

        if (is_array($value)) {
            $parent = $this->parent?->getName();
            GridFilterInput::drop(($parent ? "{$parent}_" : '') . $this->column);

            return null;
        }

        return parent::condition($inputs);
    }
}