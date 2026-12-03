<?php

declare(strict_types=1);

namespace App\Support;

/** a feature call that must be answered has no owner that can answer it (nobody registered it, or its feature is switched off): see FeatureCalls::require() */
final class FeatureCallUnavailable extends \RuntimeException
{
}
