<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use Modules\PaymentGateways\Entities\Coin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;
use Encore\Admin\Controllers\HasResourceActions;

class CoinController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'coins';
    public $hiddenColumns = [];
       public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('coins'))
            ->body($this->grid()));
    }

   
    

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('coins'))
            ->body($this->form()));
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return $this->form()->store();
    }



    /** The gateway row whose packages these are: the {paymentGatwayId} of the route (coins/{paymentGatwayId}), 0 when there is none. */
    private function gatewayId(): int
    {
        return (int) (request()->route('paymentGatwayId') ?? request('paymentGatwayId') ?? 0);
    }

    protected function grid()
    {
        $paymentGatwayId = $this->gatewayId();
        $grid = new Grid(new Coin);
        $grid->model()->where("payment_gateway_id", $paymentGatwayId);
        $grid->id(__('ID'));
        $grid->column('usd', __('paymentgateways::admin.package_price'))->display(fn ($usd) => \Modules\PaymentGateways\Admin\Support\GridCells::amount($usd, asset('images/dollar.jpg')));
        $grid->column('coin', __('paymentgateways::admin.package_coins'))->display(fn ($coin) => \Modules\PaymentGateways\Admin\Support\GridCells::amount($coin, \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon()));
        $grid->column('status', __('status'))->display(fn () => \App\Admin\Grid\KitCell::toggle((int) $this->status !== 0, \Modules\PaymentGateways\Support\GatewayActivation::packageUrl((int) $this->payment_gateway_id, (int) $this->id), __('paymentgateways::admin.gateway_switch'), 'status', 'PUT', false));
        $this->extendGrid($grid);
        $grid->disableExport();
        $grid->actions(function ($actions) {
            $actions->disableView();
        });

        $grid->tools(function (Grid\Tools $tools) {
            $url = url('admin/payment-coins');
            $backLabel = __('Back');
            $customButtonHTML = <<<HTML
                     <div class="pnl-contents">
                        <a href="{$url}" class="pnl-btn pnl-btn--primary pnl-btn--sm pnl-mr-10">
                            <i class="fa fa-arrow-left"></i> {$backLabel}
                        </a>
                    </div>
                HTML;
            $tools->append($customButtonHTML);
        });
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
        $show = new Show(Coin::findOrFail($id));

        $show->id('ID');
        $show->usd('usd');
        $show->coin('coin');
        $this->extendShow($show);
        return $show;
    }


    public function edit($id, Content $content)
    {
        $id = request()->route('id');
        $form = $this->form()->edit($id);
        return parent::edit($id, $content
            ->header(trans('admin.edit'))
            ->description(trans('admin.description'))
            ->body($form));
    }
    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('coins'))
            ->body($this->detail($id)));
    }

    public function update($id)
    {
        Permission::check('edit-' . $this->permission_name);

        $id = request()->route('id');
        return $this->form()->update($id);
    }

    protected function form()
    {
        $form = new Form(new Coin);

        $form->display(__('ID'));
        $form->hidden('payment_gateway_id')->value($this->gatewayId() ?: null);
        $form->text('usd', __('paymentgateways::admin.package_price'))->rules('numeric|min:0');
        $form->text('coin', __('paymentgateways::admin.package_coins'));
        // the discount is the admin's figure for a package of a charging agency only; the price after it is worked out where it is shown
        $gatewayId = (int) ($this->gatewayId() ?: \Modules\PaymentGateways\Entities\Coin::query()->whereKey((int) request()->route('id'))->value('payment_gateway_id'));
        $forAgency = $gatewayId > 0 && \Modules\PaymentGateways\Entities\PaymentCoin::query()->whereKey($gatewayId)->value('package_type') === 'shipping_agency';
        if ($forAgency) {
            $form->text('discount_percent', __('paymentgateways::admin.package_discount'))->rules('nullable|numeric|between:0,100');
        }
        $form->saving(function (Form $form) use ($forAgency) {
            // the gateway of a new package is the one in the path of the screen (coins/{paymentGatwayId}), never a value the form posted
            if (($gateway = $this->gatewayId()) > 0) {
                $form->payment_gateway_id = $gateway;
            }
            if (! $forAgency) {
                $form->discount_percent = null;
            } elseif ($form->discount_percent === '') {
                $form->discount_percent = null;
            }
        });
        $form->switch('status', __('status'))->states([
            'on' => ['value' => 1, 'text' => __('paymentgateways::admin.state_open'), 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => __('paymentgateways::admin.state_closed'), 'color' => 'default'],
        ])->default(1);
        return $form;
    }
}
