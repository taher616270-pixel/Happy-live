<?php

declare(strict_types=1);

namespace App\Rewards\Contracts;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\RevokeOutcome;

/**
 * A reward kind whose grant can be taken back (a VIP level, a ware, a badge). Coins, gifts and special ids cannot: they do not implement it,
 * and asking Rewards to revoke them answers "cannot revoke", never an exception.
 */
interface RevocableKind extends RewardKind
{
    /** take back what this kind granted for `$origin` (the `receive_type` the grant wrote); `$target` null means every item granted under it */
    public function revoke(int $userId, int|string|null $target, GrantOrigin $origin): RevokeOutcome;
}
