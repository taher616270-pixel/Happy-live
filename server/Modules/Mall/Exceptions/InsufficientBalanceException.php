<?php

declare(strict_types=1);

namespace Modules\Mall\Exceptions;

final class InsufficientBalanceException extends \RuntimeException
{
    public function __construct(public readonly int $required, public readonly int $available)
    {
        parent::__construct('insufficient balance');
    }
}
