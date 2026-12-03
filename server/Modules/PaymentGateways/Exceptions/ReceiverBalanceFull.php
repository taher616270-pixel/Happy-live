<?php

namespace Modules\PaymentGateways\Exceptions;

/** the coins a charge adds would take the receiver's balance past the largest one: a deliberate refusal whose message is the words the sender reads (nothing was moved) */
final class ReceiverBalanceFull extends \Exception
{
}
