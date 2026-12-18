<?php

namespace App\Admin\Fields;

use App\Admin\Fields\Concerns\OpensItsPickerOnTheKit;
use Encore\Admin\Form\Field\BelongsToMany as BaseBelongsToMany;

/** belongsToMany() whose "Choose" modal pages and filters on the kit's grid; see OpensItsPickerOnTheKit. */
class BelongsToMany extends BaseBelongsToMany
{
    use OpensItsPickerOnTheKit;
}
