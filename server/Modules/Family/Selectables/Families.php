<?php

namespace Modules\Family\Selectables;

use Modules\Family\Entities\Family;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;
use Illuminate\Support\Facades\Auth;

class Families extends Selectable
{

    public $model = Family::class;

    public function make()
    {
        if (in_array(Auth::user()->type, ['country', 'sub_country', 'region', 'sub_region'])) {
            // PortalScope: a country with no country_id or an empty region sees no family, not the country-0 ones.
            \App\Support\Scope\PortalScope::current()->constrain($this->model());
        }
        $this->column('id');
        $this->column('name', __('name'));
        $this->column('image', __('img'))->display(function ($path) {
            $url = getImagePath($path);
            return handleShowImageWithTypes($this->id, $url, 50, 50);
        });

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
