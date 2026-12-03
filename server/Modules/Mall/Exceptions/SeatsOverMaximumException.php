<?php

namespace Modules\Mall\Exceptions;

use DomainException;

/**
 * The CP couple-slots card cannot hold more couple slots than SeatsCard::MAX_SEATS: a purchase that would pass it is refused before
 * the buyer pays for couple slots he cannot get (and rolled back whole when the card moved under him in between).
 */
class SeatsOverMaximumException extends DomainException
{
}
