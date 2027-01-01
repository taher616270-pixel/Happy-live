<?php

declare(strict_types=1);

namespace Modules\Vip\Support;

/** The balance does not cover a VIP purchase; HandlesApiExceptions answers it with the wallet's own insufficient-balance shape. */
final class ShortOfCoins extends \Exception
{
    public function __construct(public readonly int $required, public readonly int $available)
    {
        parent::__construct('insufficient balance');
    }
}
