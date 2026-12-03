<?php

declare(strict_types=1);

namespace App\Support\Account;

/** a listener halted a delete or a restore (returned false) after the balances were settled: the transaction rolls back and the model answers false */
final class AccountActionHalted extends \RuntimeException
{
}
