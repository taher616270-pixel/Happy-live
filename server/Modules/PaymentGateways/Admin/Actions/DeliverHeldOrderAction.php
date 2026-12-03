<?php

namespace Modules\PaymentGateways\Admin\Actions;

use App\Http\Middleware\AuthenticateWeb;
use Encore\Admin\Actions\RowAction;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Services\HeldOrderDelivery;
use Modules\Wallet\Entities\CoinLog;

/**
 * "Deliver the held order": the coins of an order that was paid and kept pending because the balance was full are added again, through the
 * gateway's own idempotent path (HeldOrderDelivery). The press carries no amount: the order's own coins are the only coins that can move.
 */
class DeliverHeldOrderAction extends RowAction
{
    public const PERMISSION = 'payment_gateways.deliver-held-orders';

    public $name;

    public function __construct()
    {
        parent::__construct();
        $this->name = __('paymentgateways::admin.held_orders.deliver');
    }

    /** _handle_action_ is postable on its own and never passes the screen that drew the button: the same capability is judged here */
    public function authorize($user, $model = null): bool
    {
        return self::mayDeliver($user) && ($model === null || $model instanceof CoinLog);
    }

    public static function mayDeliver($user): bool
    {
        return $user !== null
            && AuthenticateWeb::panelOwnsType('admin', $user->type ?? null)
            && ($user->can(self::PERMISSION) || $user->can('*'));
    }

    public function handle(Model $model, Request $request)
    {
        if (! self::mayDeliver(Admin::user())) {
            return $this->response()->error(__('you dont have permission'))->refresh();
        }

        $result = app(HeldOrderDelivery::class)->deliver((int) $model->getKey(), (int) Admin::user()->id);

        return match ($result) {
            HeldOrderDelivery::DELIVERED => $this->response()->success(__('paymentgateways::admin.held_orders.delivered'))->refresh(),
            HeldOrderDelivery::STILL_FULL => $this->response()->error(__('paymentgateways::admin.held_orders.still_full'))->refresh(),
            HeldOrderDelivery::NOT_HELD => $this->response()->warning(__('paymentgateways::admin.held_orders.not_held'))->refresh(),
            default => $this->response()->error(__('paymentgateways::admin.held_orders.failed'))->refresh(),
        };
    }

    public function dialog()
    {
        $this->confirm(__('paymentgateways::admin.held_orders.confirm'), '', []);
    }
}
