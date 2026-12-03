<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Divider as BaseDivider;

/** A divider inside a form on the kit grid (form engine): a rule across both columns, with its title as a small heading when it has one. */
class Divider extends BaseDivider
{
    public function render()
    {
        return view('admin::form.divider', ['title' => $this->title])->render();
    }
}
