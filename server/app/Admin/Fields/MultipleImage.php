<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\MultipleImage as BaseMultipleImage;

/** See NamesUploadsByContent and RendersUploadOnTheKit. Registered in app/Admin/bootstrap.php. */
class MultipleImage extends BaseMultipleImage
{
    use NamesUploadsByContent;
    use RendersUploadOnTheKit;

    protected $view = 'admin::form.file';
}
