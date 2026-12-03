<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field;

/**
 * Every item and grant has a duration, always typed WITH a unit (days / months / years) and never empty, never 0, never
 * "for ever". `$form->duration('expire', label)` is the one field for it: the operator types a number and picks a unit, a small script
 * keeps ONE hidden input holding the whole days, and that hidden input is the column the form posts. The server therefore only ever
 * sees days and judges them with \App\Support\DayCount::formRules() - the unit is a convenience, not a second source of truth.
 *
 * `->maxDays(255)` for the columns that cannot hold more; the default is what the column of a pack's end can hold (\App\Support\DayCount::maxDays()).
 */
class Duration extends Field
{
    protected $view = 'admin.fields.duration';

    protected ?int $maxDays = null;

    public function __construct($column = '', $arguments = [])
    {
        parent::__construct($column, $arguments);
        $this->maxDays = \App\Support\DayCount::maxDays();
        $this->rules(\App\Support\DayCount::formRules($this->maxDays));
    }

    public function maxDays(int $max): self
    {
        $this->maxDays = $max;
        // replace the default ceiling rule
        $this->rules = array_values(array_filter((array) $this->rules, fn ($r) => ! (is_string($r) && str_starts_with($r, 'max:'))));
        $this->rules(['max:' . $max]);

        return $this;
    }

    public function variables(): array
    {
        $this->addVariables(['maxDays' => $this->maxDays, 'units' => array_keys(array_filter(\App\Support\DayCount::UNIT_DAYS, fn ($f) => $f >= 1))]);

        return parent::variables();
    }
}
