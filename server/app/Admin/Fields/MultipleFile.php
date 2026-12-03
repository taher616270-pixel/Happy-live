<?php

namespace App\Admin\Fields;

use Encore\Admin\Form\Field\MultipleFile as BaseMultipleFile;

/** See NamesUploadsByContent and RendersUploadOnTheKit. Registered in app/Admin/bootstrap.php. */
class MultipleFile extends BaseMultipleFile
{
    use NamesUploadsByContent;
    use RendersUploadOnTheKit;

    protected $view = 'admin::form.file';
}
