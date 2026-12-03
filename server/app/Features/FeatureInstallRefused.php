<?php

declare(strict_types=1);

namespace App\Features;

/** feature:install refuses on purpose (corrupt statuses file, lock held): the message is written for the operator. */
final class FeatureInstallRefused extends \RuntimeException
{
}
