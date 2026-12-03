<?php

declare(strict_types=1);

namespace Modules\Wallet\Exceptions;

/** A credit or a correction would take a balance past what every screen and script can hold exactly (9e15): it is refused, never trimmed. */
final class BalanceCeilingExceeded extends \DomainException
{
}
