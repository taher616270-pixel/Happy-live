<?php

namespace Modules\Mall\Exceptions;

use RuntimeException;

/**
 * voice-room/meow-live-backend#423: a purchase decides what to do with the buyer's pack (extend it, add to it, start a
 * new one) from a read made BEFORE its transaction. The pack is read again under lock inside the transaction; when it is
 * no longer in the state the decision was made for (it was used, it ran out, a parallel purchase replaced it) the
 * purchase is rolled back whole - the coins with it - and the buyer is told to try again. Nothing is half done.
 */
class PackChangedDuringPurchaseException extends RuntimeException
{
}
