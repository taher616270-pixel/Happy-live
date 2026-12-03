<?php

namespace App\Exceptions;

use Exception;

/**
 * A write the panel refuses on purpose, with the reason as its message: the handler answers a toast and a redirect back (a toast
 * as JSON for ajax), never a raw 500. A feature's guard throws a subclass of this one.
 */
class PanelWriteRefused extends Exception
{
}
