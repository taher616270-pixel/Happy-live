<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * a store item or package was about to be
 * granted (or saved as a product) with no positive duration - null, 0,
 * negative, or not a whole number of days. Thrown at the service/model layer
 * so no grant path can mint an item that never expires.
 */
class InvalidDurationException extends RuntimeException implements \App\Admin\Controllers\ToastsItsMessage
{
}
