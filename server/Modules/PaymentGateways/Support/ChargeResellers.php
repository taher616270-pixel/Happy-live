<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateways\Entities\ShippingAgency;

/**
 * Who sells coins on (FeatureCalls payments.is_charge_reseller / payments.exclude_charge_resellers): the features that rank or reward
 * chargers ask whether a charger is a reseller, to leave them out or to count them. Ids are `users.id`.
 */
final class ChargeResellers
{
    public static function is(int $userId): bool
    {
        return $userId > 0 && self::table() && ShippingAgency::query()->where('app_owner_id', $userId)->exists();
    }

    /**
     * The ids that are not resellers, in the order given.
     *
     * @param  list<int|string>  $userIds
     * @return list<int>
     */
    public static function without(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), fn (int $id) => $id > 0)));
        if ($ids === [] || ! self::table()) {
            return $ids;
        }

        $resellers = array_flip(ShippingAgency::query()->whereIn('app_owner_id', $ids)->pluck('app_owner_id')->map(fn ($id) => (int) $id)->all());

        return array_values(array_filter($ids, fn (int $id) => ! isset($resellers[$id])));
    }

    private static function table(): bool
    {
        return Schema::hasTable((new ShippingAgency())->getTable());
    }
}
