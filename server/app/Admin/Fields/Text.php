<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Text as BaseText;

/**
 * The stock text field, except that an account-login column (`email`)
 * opts out of autofill. Without this Chrome fills the e-mail box above any
 * password box with the operator's own saved login. Every other text
 * field renders exactly as before. See Password for the pair.
 */
class Text extends BaseText
{
    public const LOGIN_COLUMNS = ['email'];

    public function render()
    {
        if (in_array($this->column, self::LOGIN_COLUMNS, true)) {
            $this->defaultAttribute('autocomplete', 'off');
        }

        return parent::render();
    }
}
