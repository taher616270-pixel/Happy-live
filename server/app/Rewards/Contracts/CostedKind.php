<?php

declare(strict_types=1);

namespace App\Rewards\Contracts;

use App\Services\Rewards\RewardSpec;

/**
 * A reward kind that can say what one prize of it costs the platform, in coins, at the moment it is given (coins: the amount; a VIP level, a
 * ware or a badge: the item's own value in coins when its owner has one). The engine writes it to the ledger row (`reward_grants.cost_coins`).
 * Optional on purpose: a kind that does not implement it is written as 0, and no kind has to change for the engine to give its prizes.
 */
interface CostedKind extends RewardKind
{
    /** the cost in coins of this spec; 0 when the item has no value in coins. Never negative. */
    public function costCoins(RewardSpec $spec): int;
}
