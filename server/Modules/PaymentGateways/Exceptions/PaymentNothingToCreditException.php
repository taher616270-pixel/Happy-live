<?php

namespace Modules\PaymentGateways\Exceptions;

/** the order has no coins to add (not a missing owner): the order stays open as it is and is not held as an owner problem */
class PaymentNothingToCreditException extends PaymentOwnerMissingException
{
}
