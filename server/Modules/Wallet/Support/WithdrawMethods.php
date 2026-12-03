<?php

namespace Modules\Wallet\Support;

use App\Support\FeatureCalls;

/**
 * The payout methods a withdrawal can use (bank, wallet app, card ...) belong to the payment gateways feature, which this add-on
 * does not require: it asks the installed features for them. A server without one has no method, so the list is empty and no
 * withdrawal request can be made (the dollar balance, transfers and the ledger work the same).
 *
 * A method is a plain array: id, name, name_en, image, min_value, fields: [id, name, name_en, type, validate].
 */
final class WithdrawMethods
{
    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return array_values((array) FeatureCalls::call('withdraw_methods.list', []));
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $method = FeatureCalls::call('withdraw_methods.find', null, $id);

        return is_array($method) ? $method : null;
    }
}
