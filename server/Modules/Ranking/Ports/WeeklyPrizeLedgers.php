<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Carbon\CarbonInterface;

/**
 * The registry of the features that pay a weekly prize (see {@see WeeklyPrizeLedger}). The entries live in the class (static), so every
 * instance sees them; registering the same class again replaces it quietly; flush() is for tests. With nothing registered no weekly prize exists.
 */
final class WeeklyPrizeLedgers
{
    /** @var array<class-string<WeeklyPrizeLedger>, WeeklyPrizeLedger> */
    private static array $ledgers = [];

    public function register(WeeklyPrizeLedger $ledger): void
    {
        self::$ledgers[$ledger::class] = $ledger;
    }

    public static function flush(): void
    {
        self::$ledgers = [];
    }

    public function hasWeeklyPrizes(): bool
    {
        foreach (self::$ledgers as $ledger) {
            if ($ledger->hasWeeklyPrizes()) {
                return true;
            }
        }

        return false;
    }

    public function paidSince(CarbonInterface $at): bool
    {
        foreach (self::$ledgers as $ledger) {
            if ($ledger->paidSince($at)) {
                return true;
            }
        }

        return false;
    }
}
