<?php

namespace Modules\PaymentGateways\Exceptions;

use Exception;

/** the owner's agency wallet is frozen: a deliberate, user-facing refusal that the charge screens answer with 403 and its own translated message */
final class AgencyWalletFrozenRefused extends Exception
{
}
