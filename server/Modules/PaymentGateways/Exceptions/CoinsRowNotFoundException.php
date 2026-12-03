<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Exceptions;

/**
 * The coins row a move was meant for does not exist (or is not of the kind the caller demanded): ShippingAgencyCoinsEngine::moveCoinsLocked
 * throws it from the LOCKED read. A plain RuntimeException to every existing catcher; a caller that must tell "no such row" from
 * "insufficient / overflow" (the coin_logs claim, which then answers false and leaves the log open) catches this one.
 */
final class CoinsRowNotFoundException extends \RuntimeException
{
}
