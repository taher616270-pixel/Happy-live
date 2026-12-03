<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

// The registry of dollar pots is the base's (App\Support\Money\DollarPots). This name is the SAME class (an alias, not a subclass): a feature that still names the
// wallet's class registers, locks and cuts in the one registry, and an exception, a catch or an instanceof by either name is the same thing.
class_alias(\App\Support\Money\DollarPots::class, __NAMESPACE__ . '\DollarPots');
