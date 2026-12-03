<?php

declare(strict_types=1);

namespace App\Features;

/** An upgrade task of a feature threw (or is not a loadable App\Contracts\FeatureUpgradeTask): the run stops, the task is not recorded. */
final class UpgradeTaskFailed extends \RuntimeException
{
}
