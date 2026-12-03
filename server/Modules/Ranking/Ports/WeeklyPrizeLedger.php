<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Carbon\CarbonInterface;

/**
 * PORT (ranking, read side): what a feature that pays the weekly prize of the boards can tell the ranking about what it paid, so the one-off that
 * closes the old week ({@see \Modules\Ranking\Console\FreezeLegacyWeekCommand}) can refuse to move the week while the week before it is still
 * unpaid. Registered in {@see WeeklyPrizeLedgers}; with nothing registered there is no weekly prize and nothing to wait for.
 */
interface WeeklyPrizeLedger
{
    /** is a weekly prize set up at all (a server with none has nothing unpaid) */
    public function hasWeeklyPrizes(): bool;

    /** was any weekly prize paid at or after this moment (the prize of a week is paid after the week ends) */
    public function paidSince(CarbonInterface $at): bool;
}
