<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\File as BaseFile;

/** See NamesUploadsByContent and RendersUploadOnTheKit. Registered in app/Admin/bootstrap.php. */
class File extends BaseFile
{
    use NamesUploadsByContent;
    use RendersUploadOnTheKit;

    protected $view = 'admin::form.file';
}
