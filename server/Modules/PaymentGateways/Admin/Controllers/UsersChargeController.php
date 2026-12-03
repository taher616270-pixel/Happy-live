<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Modules\PaymentGateways\Admin\Actions\UsersChargeAction;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\Setting;
use App\Models\User;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class UsersChargeController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'charge-to-user';


    /**
     * Index interface.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        if (! \Encore\Admin\Facades\Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }
        return $content
            ->title(trans('charges'))
            ->body($this->grid());
    }




    /**
     * Make a grid builder.
     *
     * @return Grid
     */

    protected function grid()
    {
        $grid = new Grid(new User());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();

        $grid->filter(function (Grid\Filter $filter) {

            $filter->expand();

            $filter->disableIdFilter();
            $filter->equal('ID', __('ID'));

            $filter->where(function ($query) {
                $query->where('name', 'like', "{$this->input}%");
            }, __('name'));

            $filter->where(function ($query) {

                $query->where('uid', $this->input);
            }, __('uid'));
        });

        $grid->model()
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
            // the columns the profile and the levels add to users are read only where those features put them
            ->select(array_merge(['id', 'name', 'uid', 'coin_balance'], array_values(array_filter(
                ['country_id', 'sender_level', 'received_level'],
                fn (string $column): bool => \App\Support\SchemaProbe::hasColumn('users', $column),
            ))))
            // and so are the relations of those features
            ->with(array_values(array_filter(
                ['profile', 'country', 'senderLevel', 'receiverLevel'],
                fn (string $relation): bool => (new User())->isRelation($relation),
            )))
            ->orderByDesc('id');

        $grid->id(__('ID'));

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this);
        });

        $grid->column('coin_balance', __('coins'))->display(fn ($coin) => \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format((float) $coin), \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon()));
        
        if (\Encore\Admin\Facades\Admin::user()->can('add-switch-' . $this->permission_name) || \Encore\Admin\Facades\Admin::user()->can('*') || \Encore\Admin\Facades\Admin::user()->can('history-switch-' . $this->permission_name)) {
            $grid->column('actions', __('Actions'))
                ->display(function () {

                    return (new UsersChargeAction())->setUserId($this->id)->render();
                })->style('white-space: nowrap; width: 100px;');
        }

        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableActions();

        return $grid;
    }

}
