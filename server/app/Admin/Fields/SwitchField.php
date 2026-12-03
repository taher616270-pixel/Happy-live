<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field;
use Encore\Admin\Form\Field\SwitchField as BaseSwitchField;

/**
 * A switch drawn as the kit switch row (form engine; resources/views/vendor/admin/form/switchfield.blade.php) instead of bootstrap-switch: the
 * value is turned into its state (on / off) as laravel-admin does, and public/js/panel-kit.js keeps the hidden on / off input in step.
 */
class SwitchField extends BaseSwitchField
{
    public function render()
    {
        if (! $this->shouldRender()) {
            return '';
        }

        foreach ($this->states as $state => $option) {
            if ($this->value() == $option['value']) {
                $this->value = $state;
                break;
            }
        }

        return Field::render();
    }
}
