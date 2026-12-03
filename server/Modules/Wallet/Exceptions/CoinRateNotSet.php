<?php

declare(strict_types=1);

namespace Modules\Wallet\Exceptions;

/** The wallet is installed but has no coin price: it was never seeded and nobody set one. Not answered with a default. */
final class CoinRateNotSet extends \App\Exceptions\CoinRateUnavailable
{
}
