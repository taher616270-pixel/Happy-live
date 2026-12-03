<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field;
use Encore\Admin\Form\Field\Radio as BaseRadio;

/**
 * Radio buttons drawn as the kit choices (form engine; resources/views/vendor/admin/form/radio.blade.php) without iCheck's old skin. A radio that
 * shows or hides other fields (when()) keeps laravel-admin's iCheck path: its cascade listens to iCheck's own event.
 */
class Radio extends BaseRadio
{
    public function render()
    {
        if (! empty($this->conditions)) {
            return parent::render();
        }

        $this->addVariables(['options' => $this->options, 'checked' => $this->checked, 'inline' => $this->inline]);

        return Field::render();
    }
}
