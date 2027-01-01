<?php

namespace Modules\Vip\Admin\Selectables;

use Modules\Vip\Entities\VipPrivilege;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;
use App\Support\I18n\Translated;

class Privileges extends Selectable
{

    public $model = VipPrivilege::class;

    // every kind on one page: the pager links of the base grid carry only ?page=N (no selectable name), which _handle_selectable_ refuses (403)
    protected $perPage = 100;

    public function make()
    {
        // only the kinds the installed features registered, and not the one every level has (the VIP icon)
        \Modules\Vip\Support\Privileges\PrivilegeKinds::sync();
        $this->model()->whereIn('type', \Modules\Vip\Support\Privileges\PrivilegeKinds::selectable());

        $this->column('id');
        $this->column('name')->display(function ($name) {
            return app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($this->type, Translated::of($this, 'name') ?: $name);
        });
        $this->column('img1', __('Image'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id, 'auto', 'sm');
        });

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
