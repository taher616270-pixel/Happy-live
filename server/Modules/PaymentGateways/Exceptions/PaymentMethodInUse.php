<?php

namespace Modules\PaymentGateways\Exceptions;

/** A payment method that withdrawal requests still point at is not deleted: the message is a translated sentence for the admin who pressed delete. */
final class PaymentMethodInUse extends \LogicException
{
}
