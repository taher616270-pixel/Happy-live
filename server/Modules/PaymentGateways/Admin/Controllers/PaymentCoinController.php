<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Modules\PaymentGateways\Admin\Controllers\Concerns\PaymentCoinPackageScreen;

/** The users' recharge centre: the recharge gateways whose package_type is 'user' (the screen is PaymentCoinPackageScreen). */
class PaymentCoinController extends MainController
{
    use PaymentCoinPackageScreen;

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'paymentCoin';
    public $permission_name = 'payment-coin';

    protected function packageType(): string
    {
        return 'user';
    }

    protected function screenTitle(): string
    {
        return __('Recharge Center');
    }

    protected function hasStatusScopes(): bool
    {
        return true;
    }
}
