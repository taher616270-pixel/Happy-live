<?php

namespace App\Admin\Fields;

use App\Admin\Rules\PanelHexColor;
use Encore\Admin\Form\Field\Color as BaseColor;

/**
 * `$form->color('column', 'Label')` drawn as the kit's <x-panel.color-input> (form engine; resources/views/vendor/admin/form/color.blade.php): the HEX code in view and
 * pasteable, the kit's own picker behind the swatch, never the browser's RGB one or bootstrap-colorpicker. The call in a feature stays as it was. What is saved is always #RRGGBB
 * (upper case); a value that is not a colour is refused with the field's error. hex() / rgb() / rgba() are accepted and ignored: the format is one.
 */
class Color extends BaseColor
{
    protected static $css = [];

    protected static $js = [];

    protected $view = 'admin::form.color';

    public function __construct($column = '', $arguments = [])
    {
        parent::__construct($column, $arguments);
        $this->rules([new PanelHexColor()]);
    }

    public function prepare($value)
    {
        return PanelHexColor::normalize(is_string($value) ? $value : null) ?? $value;
    }

    public function render()
    {
        return \Encore\Admin\Form\Field::render();
    }
}
