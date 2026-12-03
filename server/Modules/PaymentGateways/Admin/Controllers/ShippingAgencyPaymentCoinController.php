<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Modules\PaymentGateways\Admin\Controllers\Concerns\PaymentCoinPackageScreen;

/** The charging agents' recharge gateways: the rows whose package_type is 'shipping_agency' (the screen is PaymentCoinPackageScreen). */
class ShippingAgencyPaymentCoinController extends MainController
{
    use PaymentCoinPackageScreen;

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'paymentCoin';
    public $permission_name = 'shipping-agency-payment-coin';

    protected function packageType(): string
    {
        return 'shipping_agency';
    }

    protected function screenTitle(): string
    {
        return trans('payment-coins');
    }
}
