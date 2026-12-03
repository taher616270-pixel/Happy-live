<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Ledger;

/** The ledger takes no movement of a deleted account (only its give-up after the restore period). Thrown in every mode, shadow included: the caller must not go on. */
final class DeletedAccountRefused extends \LogicException
{
}
