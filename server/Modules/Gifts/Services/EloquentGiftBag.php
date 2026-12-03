<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use Modules\Gifts\Support\Gifts\GiftBag;
use Modules\Gifts\Entities\UserGift;

/** The gifts feature's answer to the GiftBag port: one row of user_gifts per grant. */
final class EloquentGiftBag implements GiftBag
{
    public function grant(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        UserGift::insert($rows);
    }
}
