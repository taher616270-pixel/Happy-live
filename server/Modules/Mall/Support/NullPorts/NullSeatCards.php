<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Modules\Mall\Contracts\SeatCards;
use App\Models\User;

/** Without the bag there is no couple-slots card: nothing on offer, nothing sold, no card held. */
final class NullSeatCards implements SeatCards
{
    public function held(int $userId, ?int $price = null): array
    {
        return ['seats' => 3, 'product' => null];
    }

    public function expiredCount(int $userId): int
    {
        return 0;
    }

    public function sell(User $user, int $productId, ?int $price = null): array
    {
        return ['result' => SeatCards::NO_SUCH_PRODUCT];
    }
}
