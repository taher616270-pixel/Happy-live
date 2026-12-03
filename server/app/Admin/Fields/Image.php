<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\Image as BaseImage;

/** See NamesUploadsByContent and RendersUploadOnTheKit. Registered in AppServiceProvider and app/Admin/bootstrap.php. */
class Image extends BaseImage
{
    use NamesUploadsByContent;
    use RendersUploadOnTheKit;

    protected $view = 'admin::form.file';
}
