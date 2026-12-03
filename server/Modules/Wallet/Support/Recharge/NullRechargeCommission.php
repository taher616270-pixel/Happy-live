<?php

declare(strict_types=1);

namespace Modules\Wallet\Support\Recharge;

/** a base without a commission-paying feature: a recharge earns nobody anything */
final class NullRechargeCommission implements RechargeCommission
{
    public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
    {
        // nothing is kept for a later replay: if the invitation feature is closed by mistake, support must be able to see what was skipped
        \Illuminate\Support\Facades\Log::warning('RechargeCommission: no feature serves it, commission on a charge not booked', [
            'user_id' => $userId, 'amount' => $amount, 'charge_id' => $chargeId, 'source' => $source,
        ]);
    }

    public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
    {
        $this->book($userId, $amount, $chargeId, $source);
    }
}
