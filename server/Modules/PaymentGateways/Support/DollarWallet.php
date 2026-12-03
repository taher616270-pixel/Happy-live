<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\FeatureCalls;

/** The dollar wallet's own line for a transfer belongs to the dollar wallet feature; without it there is no such line to write. */
final class DollarWallet
{
    public static function storeTransaction(int $userId, string $type, float $amount, ?string $group = null, ?string $description = null, mixed $descriptionData = null, string $message = 'charge'): void
    {
        FeatureCalls::call('dollar_wallet.store_transaction', null, $userId, $type, $amount, $group, $description, $descriptionData, $message);
    }
}
