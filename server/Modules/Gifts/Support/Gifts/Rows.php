<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Database\Eloquent\Builder;

/**
 * One place a feature reaches the gifts' rows without naming the gifts feature: the gift log (through the ledger port) and the gift
 * catalogue (through its port). With the gifts on these are the real queries and classes; without them every query answers nothing and
 * the classes are inert stand-ins, so a screen or a relation that is never used without gifts still loads.
 */
final class Rows
{
    /** Is the gifts feature there? */
    public static function installed(): bool
    {
        return app(GiftCatalogue::class)->installed();
    }

    /** A query on the gift log (the ledger's own). */
    public static function logs(): object
    {
        return app(GiftLedger::class)->logs();
    }

    /** A query on the gifts. */
    public static function gifts(): object
    {
        return app(GiftCatalogue::class)->query();
    }

    /** The class of a gift row, for relations and grids; AbsentGift without the gifts. */
    public static function giftModel(): string
    {
        return app(GiftCatalogue::class)->modelClass() ?: AbsentGift::class;
    }

    /** The class of a gift-log row, for grids; AbsentGiftLog without the gifts. */
    public static function logModel(): string
    {
        $logs = self::logs();

        return $logs instanceof Builder ? $logs->getModel()::class : AbsentGiftLog::class;
    }

    /** The panel's gift picker for forms; the stand-in picker without the gifts. */
    public static function giftSelectable(): string
    {
        return app(GiftCatalogue::class)->selectableClass() ?: AbsentGift::class;
    }
}
