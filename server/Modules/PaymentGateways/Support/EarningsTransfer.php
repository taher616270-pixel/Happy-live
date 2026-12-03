<?php

namespace Modules\PaymentGateways\Support;

/**
 * users.earnings_transfer_enabled: 1 = this user's transfers are blocked; 0 and NULL (a row nobody ever switched, the way the panel's BD grid draws it) are not. A row that
 * does not carry the column AT ALL (the column is missing, or the query did not select it) is blocked: with no answer nobody moves money. One reading for every check
 * of the charge line.
 */
final class EarningsTransfer
{
    public static function blocked($user): bool
    {
        if ($user instanceof \Illuminate\Database\Eloquent\Model) {
            $attributes = $user->getAttributes();
        } elseif (is_object($user)) {
            $attributes = get_object_vars($user);
        } else {
            // null, an array, a scalar: not a user row, so no answer: blocked
            return true;
        }
        if (! array_key_exists('earnings_transfer_enabled', $attributes)) {
            return true;
        }

        return (int) ($attributes['earnings_transfer_enabled'] ?? 0) === 1;
    }
}
