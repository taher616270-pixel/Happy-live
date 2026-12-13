<?php

namespace Modules\AgencyApp\Selectables;


use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Grid\Filter;
use Encore\Admin\Grid\Selectable;
use Illuminate\Support\Facades\Auth;

class Agencies extends Selectable
{

    public $model = Agency::class;

    public function make()
    {
        if (in_array(Auth::user()->type, ['country', 'sub_country'])) {
            // the countries of the signed-in account's scope (an assistant works in its manager's, none when the manager is gone - Ziad's R5),
            // not the account's own column, which an assistant keeps from the day it was made. accountScope(), never the lookup of an account: that one
            // describes an account a picker is ASKED about (AdminRecordScope)
            $countries = array_values(array_filter(
                array_map('intval', app(\App\Contracts\AdminRecordScope::class)->accountScope()['area_ids'] ?? []),
                fn (int $id) => $id > 0
            ));
            if ($countries === []) {
                $this->model()->whereRaw('1 = 0');
            } else {
                $this->model()->where('type', 1)->whereIn('country_id', $countries);
            }
        }
        $this->column('id');
        $this->column('name', __('name'));
        $this->column('img', __('img'))->display(function ($path) {
            /** @var IlluminateDatabaseloquentModel $this */
            $url = getImagePath($path);
            return handleShowImageWithTypes($this->id, $url, 50, 50);
        });

        $this->filter(function (Filter $filter) {
            $filter->like('name');
        });
    }
}
