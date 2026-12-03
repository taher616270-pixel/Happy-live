<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Number as BaseNumber;
use Encore\Admin\Form\Field\Text;

/**
 * A number drawn as the kit stepper (form engine; resources/views/vendor/admin/form/number.blade.php) instead of bootstrap-number-input's
 * coloured buttons and fixed 100px width. min() / max() / the value work as before.
 */
class Number extends BaseNumber
{
    protected $view = 'admin::form.number';

    public function render()
    {
        $this->default($this->default);

        return Text::render();
    }
}
