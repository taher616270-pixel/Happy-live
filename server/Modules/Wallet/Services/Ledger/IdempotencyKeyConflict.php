<?php

namespace Modules\Wallet\Services\Ledger;

/**
 * A key that is already spent was used again for a DIFFERENT operation (another type, direction or amount). Not a replay.
 */
final class IdempotencyKeyConflict extends \DomainException
{
}
