<?php

namespace Modules\PaymentGateways\Exceptions;

use RuntimeException;

/** the coins a withdrawal approval would take are no longer all there and held on the agency (the hold was lowered or the balance spent some other way) */
final class ShippingAgencyHoldShortException extends RuntimeException
{
}
