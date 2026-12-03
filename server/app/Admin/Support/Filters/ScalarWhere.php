<?php

namespace App\Admin\Support\Filters;

use App\Admin\Support\GridFilterInput;
use Encore\Admin\Grid\Filter\Presenter\Checkbox;
use Encore\Admin\Grid\Filter\Presenter\MultipleSelect;
use Encore\Admin\Grid\Filter\Where;
use Illuminate\Support\Arr;

/**
 * Grid\Filter\Where, ignoring an array unless the filter is drawn as a multiple select or a set of checkboxes (the only presenters that
 * send one): the closure of a where() filter reads `$this->input` as a scalar (`like "%{$this->input}%"`), so an array is a 500 there too.
 */
class ScalarWhere extends Where
{
    public function condition($inputs)
    {
        $key = $this->column ?: static::getQueryHash($this->where, $this->label);
        $value = Arr::get($inputs, $key);

        if (is_array($value) && ! ($this->presenter() instanceof MultipleSelect || $this->presenter() instanceof Checkbox)) {
            $parent = $this->parent?->getName();
            GridFilterInput::drop(($parent ? "{$parent}_" : '') . $key);

            return null;
        }

        return parent::condition($inputs);
    }
}