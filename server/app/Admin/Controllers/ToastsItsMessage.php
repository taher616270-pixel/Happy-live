<?php

namespace App\Admin\Controllers;

/**
 * Marks an exception whose message is written for the operator and may be shown in the
 * panel's toast as it is (see SafeHandleController). Anything not marked, and not a plain
 * \Exception / \RuntimeException / ValidationException, is reported and replaced by a
 * generic message.
 */
interface ToastsItsMessage extends \Throwable
{
}
