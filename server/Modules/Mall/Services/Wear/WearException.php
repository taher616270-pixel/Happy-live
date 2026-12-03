<?php

namespace Modules\Mall\Services\Wear;

/**
 * A wear that cannot happen: the pack is not the user's, is not of a wearable type, or no longer holds its item.
 * Thrown (never returned) so the transaction it runs in rolls back whole.
 */
final class WearException extends \DomainException
{
}
