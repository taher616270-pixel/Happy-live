<?php

namespace Modules\PaymentGateways\Selectables;

use Encore\Admin\Grid\Filter;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Encore\Admin\Grid\Selectable;
use Illuminate\Support\Facades\Auth;

class ShippingAgencies extends Selectable
{

    public $model = ShippingAgency::class;

    /**
     * A country or region account, or an assistant of one, picks only the charge agencies of ITS territory (a country: its country; a region: the
     * countries of the region). The countries come from the account scope (the parent's for an assistant), never from the assistant's own row: an assistant whose manager was deleted or moved to another country
     * has no territory (or the new one), not the country his own row still says. A closed scope ([0]) matches no agency.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Encore\Admin\Grid\Model  $query
     */
    public static function constrain($query): void
    {
        if (in_array(Auth::user()->type, ['country', 'sub_country', 'region', 'sub_region'], true)) {
            $query->where('type', 2)->whereIn('country_id', app(\App\Contracts\AdminRecordScope::class)->accountScope()['area_ids']);
        }
    }

    public function make()
    {
        self::constrain($this->model());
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
