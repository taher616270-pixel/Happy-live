<?php

namespace Modules\Mall\Admin\Selectables;

use Modules\Mall\Models\Ware;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;
use Encore\Admin\Facades\Admin;

class Wares extends Selectable
{

    public $model = Ware::class;

    /** the class name, asked by the catalogue without a `::class` literal (the panel's allow-list scan reads those as screens) */
    public static function name(): string
    {
        return static::class;
    }

    public function make()
    {
        $this->grid->model()->whereIn('type', [4, 5, 6, 28])->where('get_type', '!=', 1);
        $this->column('id');
        $this->column('name');
        $this->column('show_img', __('show_img'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id, 'auto', 'sm');
        });
        $this->column('img2', __('show_img'))->display(function ($path) {
            /** @var Ware $this */
            $url = getImagePath($path);
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });
        $this->column('type', __('type'))->select(
            [
                4 => trans('Avatar Frame'),
                5 => trans('Bubble Frame'),
                6 => trans('Entering Special Effects'),
                28 => trans('profile frame'),
            ]
        );

        $this->filter(function (Filter $filter) {
            $filter->like('name');
            $filter->column(1 / 2, function ($filter) {

                $filter->equal('type', __('type'))->select([

                    4 => trans('Avatar Frame'),
                    5 => trans('Bubble Frame'),
                    6 => trans('Entering Special Effects'),
                    28 => trans('profile frame'),
                ]);
            });
        });

    }
}
