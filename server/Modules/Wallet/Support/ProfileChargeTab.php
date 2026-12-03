<?php

namespace Modules\Wallet\Support;

use Modules\Wallet\Entities\Charge;
use Illuminate\Database\Eloquent\Builder;

/**
 * The "charge" tab of an account profile (user profile on the country, region and BD portals; the region account's own profile): the
 * charges the profile's subject RECEIVED or PAID. Two things are fixed here, 
 *
 *  - The list was `Charge::query()->when(type == 'receiver', ...)->when(type == 'charger', ...)`: any other `type` (`?type=zzz`, an empty
 *    one, an array) matched neither branch, no WHERE was applied, and the tab listed EVERY charge of the platform - other countries'
 *    included. Now only the two known sides exist, anything else is the receiver side, and the query always carries the subject's own
 *    id and account type.
 *  - The tab shared the `type` parameter with the packs tab (pack type). It has its own, `charge_type`; the `?tab=charge&type=receiver|charger`
 *    links keep working (only those two values are read from `type`), and the packs tab never reads a charge value as a pack type.
 */
final class ProfileChargeTab
{
    public const RECEIVER = 'receiver';
    public const CHARGER = 'charger';

    private const SIDES = [self::RECEIVER, self::CHARGER];

    /** the side the tab shows: `charge_type` when the request has it, else the legacy `type`; anything but the two sides is the receiver */
    public static function side(): string
    {
        $value = request()->query->has('charge_type') ? request()->query('charge_type') : request()->query('type');

        return is_string($value) && in_array($value, self::SIDES, true) ? $value : self::RECEIVER;
    }

    /** the packs tab's `type`, or null when it is absent, an array or a charge side (those belong to the charge tab) */
    public static function packType(): mixed
    {
        $value = request()->query('type');

        if ($value === null || is_array($value) || (is_string($value) && in_array($value, self::SIDES, true))) {
            return null;
        }

        return $value;
    }

    /** the subject's charges: received (user_id + user_type) or paid (charger_id + charger_type) - always one of the two */
    public static function query(int|string $subjectId, string $accountType, string $side): Builder
    {
        return Charge::query()->where(function (Builder $q) use ($subjectId, $accountType, $side) {
            if ($side === self::CHARGER) {
                $q->where('charger_id', $subjectId)->where('charger_type', $accountType);
            } else {
                // an entity-ledger row (amount_type ENTITY_LEDGER) is addressed to a regions.id / countries.id: that id space overlaps
                // the account ids, so it is never a charge RECEIVED by the account that happens to carry the same number
                $q->where('user_id', $subjectId)->where('user_type', $accountType)->where(self::notEntityLedger());
            }
        });
    }

    /**
     * What an account profile's two header figures add up: the charges it received (entity-ledger rows left out, see query()) and the
     * ones it paid. One row, columns total_charges and total_spent.
     */
    public static function totals(string $accountType, int|string $accountId): ?Charge
    {
        return Charge::query()->selectRaw(
            'SUM(CASE WHEN user_type = ? AND user_id = ? AND (amount_type IS NULL OR amount_type <> ?) THEN amount ELSE 0 END) as total_charges,'
            . ' SUM(CASE WHEN charger_type = ? AND charger_id = ? THEN amount ELSE 0 END) as total_spent',
            [$accountType, $accountId, \Modules\Wallet\Entities\Charge::ENTITY_LEDGER, $accountType, $accountId]
        )->first();
    }

    private static function notEntityLedger(): \Closure
    {
        return fn (Builder $q) => $q->whereNull('amount_type')->orWhere('amount_type', '<>', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER);
    }
}
