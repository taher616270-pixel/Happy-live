<?php

namespace Modules\PaymentGateways\Http\Controllers\Panel;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\PaymentGateways\Entities\ChargeAgency as EntitiesChargeAgency;

class ChargeAgencyController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'charge-agency';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Verified Charging Agents'))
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
        return parent::show($id, $content
            ->title(trans('agency-country'))
            ->body($this->detail($id)));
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
        return parent::edit($id, $content
            ->title(trans('agency-country'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('agency-country'))
            ->body($this->form()));
    }

    protected function grid()
    {
        $grid = new Grid(new EntitiesChargeAgency());
        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->with([
                'agency',
                'agency.owner.profile',
                'agency.owner.country',
                'agency.owner.senderLevel',
                'agency.owner.receiverLevel',
            ])
            ->when($countryID, fn($q) => $q->whereHas('agency', fn($q) => $q->whereIn('country_id', $countryID)))
            ->whereHas('agency');

        $grid->id(__('ID'));
        $grid->column('agency.name', __('Agency'))->display(function ($name) {
            if (!$this->agency) {
                return;
            }
            $path = @$this->agency->img;
            $url = getImagePath($path) ?? asset('images/icon-agency.jpg');

            // the profile page is the host agencies' screen: without it the name is not a link
            $profileUrl = \Illuminate\Support\Facades\Route::has('admin.agency.profile') ? route('admin.agency.profile', ['id' => $this->agency->id]) : url('admin/charge-agency/' . $this->agency->id . '/edit');

            return \Modules\PaymentGateways\Admin\Support\GridCells::person((string) $name, 'ID: ' . $this->agency->id, $profileUrl, $url);
        });


        $grid->column('name', __('owner'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->agency->owner);
        });

        $grid->column('agency.phone', trans('phone'));
        $this->extendGrid($grid);

        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(EntitiesChargeAgency::findOrFail($id));

        $show->id(__('paymentgateways::admin.ID'));
        $show->name('name');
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
        $form = new Form(new EntitiesChargeAgency);
        $this->disableFormTools($form);

        $form->display(__('paymentgateways::admin.ID'));
        $form->select('agency_id', __('agency'))->options(function () {
            $ops = [0 => 'root'];
            // $ps = Agency::query ()->WhereDoesntHave('chargeAgency')->where("Shipping_agency",1)->get ();
            $ps = ShippingAgency::query()->get();
            foreach ($ps as $p) {
                $ops[$p->id] = $p->name;
            }
            return $ops;
        })->rules(function ($form) {
            if (!$id = $form->model()->id) {
                return 'unique:charge_agencies,agency_id';
            }
        });
        return $form;
    }
}
