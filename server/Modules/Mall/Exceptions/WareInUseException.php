<?php

namespace Modules\Mall\Exceptions;

/** A product cannot be deleted while a feature still uses it as a prize; the message says where. */
class WareInUseException extends \RuntimeException
{
}
