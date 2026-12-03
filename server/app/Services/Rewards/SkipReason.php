<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** why a grant wrote nothing (sig B1). Bad data is a Skipped outcome; a programming or database error is an exception. */
enum SkipReason: string
{
    case NotPositive = 'not_positive';
    case TargetMissing = 'target_missing';
    case NoDuration = 'no_duration';
    case HeldForever = 'held_forever';
    case MaxDuration = 'max_duration';
    case FeatureClosed = 'feature_closed';
    case Duplicate = 'duplicate';
}
