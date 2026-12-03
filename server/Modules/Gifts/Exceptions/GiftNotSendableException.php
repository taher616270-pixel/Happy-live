<?php

namespace Modules\Gifts\Exceptions;

use Exception;

/**
 * The sender is not allowed to send this gift, and the message says why.
 *
 * Thrown by the gifts feature (GiftPayment) for the two refusals every place
 * shares: not enough units in the bag, and the VIP level a gift needs. The
 * message is written for the user and is what each surface hands back - the
 * place returns it from its catch-all, the feed endpoints answer 422 with it.
 *
 * The type exists so those endpoints can answer their own status codes without
 * catching \Exception and echoing whatever a database error happens to say. It belongs to the gifts feature, with the FeedGifts port that throws it.
 */
class GiftNotSendableException extends Exception implements \App\Admin\Controllers\ToastsItsMessage
{
    //
}
