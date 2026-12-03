<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use App\Admin\Grid\KitCell;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Support\ChargingAgents;
use App\Models\User;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class CoinLogReportsController extends MainController
{
    public $permission_name = 'charger-reports';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(__('Coin Log Reports'))
            ->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new CoinLog());

        // the agents are read where there are agents: a server with none has no agencies table to ask
        $grid->model()->with(ChargingAgents::available() ? ['user:id,name', 'shippingAgency:id,name'] : ['user:id,name'])->orderBy('id', 'desc');

        // Default scope to the current month unless the admin picks an explicit
        // date range, so the grid never does a full-table ordered scan.
        if (!request()->filled('from_date') && !request()->filled('to_date')) {
            $grid->model()->whereBetween('created_at', [
                now()->startOfMonth(),
                now()->endOfMonth(),
            ]);
        }

        // SQL-level pagination; the month scope above plus the created_at
        // index keep the COUNT(*) bounded.
        $grid->paginate(20);

        $grid->filter(function($filter) {
            $filter->disableIdFilter();
            $filter->where(function ($query) {
                // FQCN since 2025_09_09_104001; short value kept for pre-migration rows.
                $legacy = $this->input === User::class ? 'user' : 'shipping_agency';
                $query->whereIn('user_type', [$this->input, $legacy]);
            }, __('type'), 'user_type')->select([
                User::class => __('User'),
                ShippingAgency::class => __('Shipping'),
            ]);
            $filter->where(function ($query) {
                $query->whereDate('created_at', '>=', $this->input);
            }, __('From Date'), 'from_date')->date();
            $filter->where(function ($query) {
                $query->whereDate('created_at', '<=', $this->input);
            }, __('To Date'), 'to_date')->date();
        });

        $grid->column('id', __('ID'))->sortable();
        $grid->column('user_type', __('Type'))->display(function ($userType) {
            if (in_array($userType, [User::class, 'user'], true)) {
                return KitCell::badge(__('User'), 'success');
            }
            if (in_array($userType, [ShippingAgency::class, 'shipping_agency'], true)) {
                return KitCell::badge(__('Shipping'), 'accent');
            }
            return e($userType);
        });

        $grid->column('model_id', __('owner'))->display(function ($modelId) {
            // a name is the owner's own text: escaped, the cell is markup
            if (in_array($this->user_type, [User::class, 'user'], true)) {
                return e($this->user->name ?? '-');
            } elseif (in_array($this->user_type, [ShippingAgency::class, 'shipping_agency'], true)) {
                return ChargingAgents::available() ? e($this->shippingAgency->name ?? '-') : '-';
            }
            return '-';
        });

        $grid->column('obtained_coins', __('obtained coins'))->sortable();
        $grid->column('trx', __('Transaction Ref'));
        $grid->column('method', __('payment method'));
        $grid->column('status', __('status'))->display(fn ($status) => (int) $status === 1
            ? KitCell::badge(__('completed'), 'success', true)
            : KitCell::badge(__('pending'), 'warning', true));

        $grid->column('created_at', __('Created At'))->date('Y-m-d H:i');

        $grid->disableCreateButton();
        $grid->disableActions();

        return $grid;
    }
}
