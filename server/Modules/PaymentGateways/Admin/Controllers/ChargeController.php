<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use Modules\PaymentGateways\Admin\Actions\ChargeAction2;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

class ChargeController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'coin-recharge';

    public function __construct()
    {
        // the list of charging agents: no agents (no agencies table) means no page
        $this->middleware('charging-agents');
    }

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

    public function store()
    {
        if (! \Encore\Admin\Facades\Admin::user()->can('*')) {
            Permission::check('create-' . $this->permission_name);
        }

        return parent::store();
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */

    protected function grid()
    {
        $grid = new Grid(new ShippingAgency());
        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereIn('country_id', $countryID)
                    ->orWhereHas('owner', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->with([
                'owner:id,name,uid',
                'owner.profile:id,user_id,avatar',
                'owner.country',
                'owner.senderLevel',
                'owner.receiverLevel',
            ]);
        $grid->disableRowSelector();

        $grid->filter(function (Grid\Filter $filter) {

            $filter->expand();

            $filter->disableIdFilter();

            $filter->where(function ($query) {
                $query->where('name', 'like', "%{$this->input}%")->orWhere('id', $this->input);
            }, __('Agency name or id'));

            $filter->where(function ($query) {
                $query->whereHas('owner', function ($q) {
                    $q->where('uid', 'like', "%{$this->input}%");
                });
            }, __('Owner uid'));
        });

        $grid->model()->orderByDesc('id');

        $grid->id(__('ID'));

        $grid->column('name', __('Agency'))
            ->display(function ($name) {
                $id = $this->id;
                $path = @$this->img;
                $defaultImage = asset("images/icon-agency.jpg");
                $url = getImagePath($path) ?? $defaultImage;

                if (!isImageExists($url)) {
                    $url = $defaultImage;
                }

                $profileUrl = \Illuminate\Support\Facades\Route::has('admin.shipping.agency.profile') ? url("admin/shipping-agencies/profile/{$id}") : url("admin/charge-agency/{$id}");

                return \Modules\PaymentGateways\Admin\Support\GridCells::person((string) $name, 'ID: ' . $id, $profileUrl, $url);
            });

        $grid->column('nameUser', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->owner);
        });

        $grid->column('coins', __('coins'))->display(fn ($coin) => \Modules\PaymentGateways\Admin\Support\GridCells::amount(number_format((float) $coin), \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon()));
        if (\Encore\Admin\Facades\Admin::user()->can('add-switch-' . $this->permission_name) || \Encore\Admin\Facades\Admin::user()->can('*') || \Encore\Admin\Facades\Admin::user()->can('charge-report-switch-' . $this->permission_name)) {
            $grid->column('actions', __('Actions'))
                ->display(function () {

                    return (new ChargeAction2())->setAgencyId($this->id)->render();
                })
                ->style('white-space: nowrap; width: 100px;');
        }

        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableActions();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Charge::findOrFail($id));

        $this->extendShow($show);
        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new Charge);

        return $form;
    }
}
