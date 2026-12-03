<?php

namespace Modules\Profile\PersonalData\Admin\Fields;

use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Support\FlagLibrary;
use Encore\Admin\Form\Field\Select;

/**
 * The country of a form, with each country's flag next to its name (public/images/flags/<iso>.svg, the base's own library) in the list and in the
 * chosen value. A kit select (resources/views/vendor/admin/form/select.blade.php: the flag rides on the option as data-image) whose picker draws
 * the picture with window.panelOptionImage (public/js/panel-kit.js), which builds it from the DOM, never from markup. Options default to
 * "no country" + every country by its name in the reader's language. Registered as $form->countrySelect().
 */
class CountrySelect extends Select
{
    protected $view = 'admin::form.select';

    public function render()
    {
        if (empty($this->options)) {
            $this->options([null => __('no country')] + Country::options());
        }

        // countries.flag is images/flags/<iso2>.svg; a country saved without it still has its iso, and the library has the file
        $flags = Country::query()->get(['id', 'flag', 'iso'])->mapWithKeys(function (Country $country) {
            $path = $country->flag ?: ($country->iso && is_file(public_path(FlagLibrary::DIR . '/' . strtolower($country->iso) . '.svg')) ? FlagLibrary::DIR . '/' . strtolower($country->iso) . '.svg' : null);

            return [$country->id => $path ? getImagePath($path) : null];
        })->filter()->all();
        $this->addVariables(['optionImages' => $flags]);

        $configs = json_encode(['allowClear' => true, 'placeholder' => ['id' => '', 'text' => $this->label]]);
        $this->script = "$(\"{$this->getElementClassSelector()}\").select2(Object.assign({$configs}, {templateResult: window.panelOptionImage, templateSelection: window.panelOptionImage}));";

        return parent::render();
    }
}
