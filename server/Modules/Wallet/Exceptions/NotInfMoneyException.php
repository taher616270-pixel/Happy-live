<?php

namespace Modules\Wallet\Exceptions;

// The refusal of a spend is the base's (App\Exceptions\NotInfMoneyException). This name is the SAME class (an alias, not a subclass): a catch by either name
// catches a throw by the other, in both directions. The translated sentence of an empty message is given to the base by the wallet's provider.
class_alias(\App\Exceptions\NotInfMoneyException::class, __NAMESPACE__ . '\NotInfMoneyException');
