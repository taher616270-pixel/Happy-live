<?php

namespace Modules\Wallet\Exceptions;

use Exception;

/**
 * A ledger row was written that does not satisfy the wallet ledger contract
 * (see Modules\Wallet\Concerns\EnforcesLedgerContract).
 *
 * This is deliberately NOT a NotInfMoneyException: that one means "the user
 * cannot afford this", which is an expected outcome of a valid request. This
 * one means the CODE is wrong — a writer disagreed with the ledger about what
 * a row means — and it must surface as a hard failure that rolls the enclosing
 * money transaction back, never as a message shown to a user.
 */
class LedgerContractException extends Exception
{
    //
}
