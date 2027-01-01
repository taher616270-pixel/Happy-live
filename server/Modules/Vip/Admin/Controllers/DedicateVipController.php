<?php

namespace Modules\Vip\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Modules\Vip\Entities\OVip;
use Encore\Admin\Grid;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Widgets\Table;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\HasResourceActions;

class DedicateVipController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'gift-VIP';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('vips dedicate'))
            ->body($this->grid()));
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return $content
            ->title(trans('vips dedicate'))
            ->body($this->detail($id));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        return $content
            ->title(trans('vips dedicate'))
            ->body($this->form()->edit($id));
    }

    public function create(Content $content)
    {
        return $content
            ->title(trans('vips dedicate'))
            ->body($this->form());
    }


    protected function grid()
    {
        $grid = new Grid(new OVip);
        $grid->model()
            ->with([
                'waresOvip:id,level,name,show_img,img2'
            ])->orderByDesc('created_at');
        $grid->id('ID');
        $grid->column('name', __('name'));
        $grid->column('price', __('price'));
        $grid->column('img', __('img'))->display(function ($path) {
            /** @var OVip $this */
            $defaultImage = asset("images/image.png");
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });

        $grid->column('ware', __('wares'))->expand(function () {

            $wares = $this->waresOvip->map(function ($ware) {
                $showaImage = \App\Admin\Support\GridImage::product(getImagePath($ware->show_img), $ware->id);
                $img = \App\Admin\Support\GridImage::product(getImagePath($ware->img2), $ware->id);

                return    [
                    'id' => $ware->id,
                    'name' => e($ware->name),
                    'show_img' => $showaImage,
                    'img2' => $img,
                ];
            });

            return new Table(
                [
                    'ID',
                    __('name'),
                    __('show_img'),
                    __('show_img'),
                ],
                $wares->toArray()
            );
        });
        $grid->column('level', __('level'));
        $grid->column('expire', __('expire'));
        if (Admin::user()->can('gift-switch-' . $this->permission_name) || Admin::user()->can('*')) {
            $grid->column('return', __('dedicate'))->display(function () {
                return (new \Modules\Vip\Admin\Actions\VipDedicateAction($this->id))->render();
            });
        }
        $grid->disableCreateButton();
        $grid->disableActions();
        $grid->disableRowSelector();
        return $grid;
    }
}
