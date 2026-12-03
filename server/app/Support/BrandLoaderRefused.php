<?php

declare(strict_types=1);

namespace App\Support;

/** The loading icon the admin sent is not acceptable: the message is a translation key the settings screen shows to him as it is. */
final class BrandLoaderRefused extends \InvalidArgumentException
{
}
