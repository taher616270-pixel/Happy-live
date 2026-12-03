<?php

namespace Modules\Wallet\Support;

/**
 * Fixed floor for internal wallet transfers to a user (self-transfer or to another user). Owner decision 2026-08-31: a plain
 * hardcoded $1, deliberately NOT a settings key (limit_daily_withdrawal is reserved for the real
 * withdrawal flow only). Shared by the wallet's own transfer and the charge-agency transfers.
 */
final class InternalTransferFloor
{
    public const MIN_USD = 1;
}
