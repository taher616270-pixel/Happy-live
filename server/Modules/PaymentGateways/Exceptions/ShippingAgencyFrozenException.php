<?php

namespace Modules\PaymentGateways\Exceptions;

use RuntimeException;

/** a frozen charge agency does not spend its own coins (a withdrawal request holds none of them) */
final class ShippingAgencyFrozenException extends RuntimeException
{
}
