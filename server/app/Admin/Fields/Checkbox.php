<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Checkbox as BaseCheckbox;

/**
 * Checkboxes drawn as the kit choices (form engine; resources/views/vendor/admin/form/checkbox.blade.php) without iCheck's old skin; "all"
 * is the kit's [data-check-all] (public/js/panel-kit.js). A checkbox group that shows or hides other fields (when()) keeps laravel-admin's iCheck
 * path: its cascade listens to iCheck's own event.
 */
class Checkbox extends BaseCheckbox
{
    public function render()
    {
        if (! empty($this->conditions)) {
            return parent::render();
        }

        $this->addVariables([
            'checked' => $this->checked,
            'inline' => $this->inline,
            'canCheckAll' => $this->canCheckAll,
            'groups' => $this->groups,
            'checkAllClass' => 'pnl-check-all',
        ]);
        $this->script = ';';   // a script of its own, so Select::render() (options, data-value) does not start select2 on the checkboxes

        return parent::render();
    }
}
