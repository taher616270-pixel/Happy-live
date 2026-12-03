<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Exceptions;

/**
 * The dollars of a transfer have no price (no conversion percent set, or less than one whole coin, or a figure that is not money). Its message is
 * the words the person reads, so the transfer's generic wrapper lets it through instead of hiding it behind "an error occurred".
 */
final class ChargePriceRefused extends \Exception
{
}
