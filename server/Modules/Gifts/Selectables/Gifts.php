<?php

namespace Modules\Gifts\Selectables;

use Modules\Gifts\Entities\Gift;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;

class Gifts extends Selectable
{

    public $model = Gift::class;

    public function make()
    {
        $this->grid->model()->orderBy('sort')->orderBy('type')->where('enable', 1);

        $this->column('id');
        $this->column('name');
        $this->column('img',__('Image'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id, 'auto', 'sm');
        });
        $this->column('price', __('price'))->display(function ($coin) {
            $path = 'coin.png';
            $url = getImagePath($path);

            $media = handleShowImageWithTypes($this->id, $url, 25, 25);

            return "<div style='display:flex; align-items:center; gap:8px;'>
                $media
                <span style='font-weight:bold; font-size:14px; color:#333;'>{$coin}</span>
            </div>";
        });

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
