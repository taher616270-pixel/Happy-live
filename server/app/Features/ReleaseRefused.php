<?php

declare(strict_types=1);

namespace App\Features;

/** feature:catalogue --sign refuses on purpose (no such module, an invalid manifest or changelog, a released version edited): the message is written for the operator. */
final class ReleaseRefused extends \RuntimeException
{
}
