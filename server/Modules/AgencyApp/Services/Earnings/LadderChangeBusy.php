<?php

namespace Modules\AgencyApp\Services\Earnings;

/** A ladder change could not start: a settlement is already running, or the sweep refused to. Shown to the operator; nothing was written. */
final class LadderChangeBusy extends \DomainException
{
}
