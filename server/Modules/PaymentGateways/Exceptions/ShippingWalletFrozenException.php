<?php

namespace Modules\PaymentGateways\Exceptions;

use RuntimeException;

/** a country manager whose wallet is frozen moves no coins to a shipping super admin */
class ShippingWalletFrozenException extends RuntimeException
{
}
