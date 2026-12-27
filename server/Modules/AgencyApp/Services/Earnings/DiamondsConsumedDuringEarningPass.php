<?php

namespace Modules\AgencyApp\Services\Earnings;

use RuntimeException;

/**
 * A salary pass gave up because ProcessTargetDiamonds consumed the monthly
 * counter between the pass reading it and locking the salary row.
 *
 * Nothing was written and target_earning_needs_update stays raised, so the next sweep
 * recomputes from the consumed counter. A screen that recalculates on demand
 * can therefore render what is already stored instead of failing.
 */
final class DiamondsConsumedDuringEarningPass extends RuntimeException
{
}
