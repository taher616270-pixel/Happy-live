<?php

namespace App\Admin\Fields;

use App\Admin\Fields\Concerns\OpensItsPickerOnTheKit;
use Encore\Admin\Form\Field\BelongsTo as BaseBelongsTo;

/** belongsTo() whose "Choose" modal pages and filters on the kit's grid; see OpensItsPickerOnTheKit. */
class BelongsTo extends BaseBelongsTo
{
    use OpensItsPickerOnTheKit;
}
