<?php

declare(strict_types=1);

namespace Modules\Mall\Contracts;

use App\Models\User;

/**
 * PORT (bag): the couple-slots card, the product (a ware of type 100) that adds couple slots to a couple. The couples feature sells and shows it through
 * this and never reads the wares or the packs itself. The bag binds the real one from its provider; a base without it binds NullSeatCards:
 * no product is on offer, nothing is sold, no card is held.
 *
 * Product shape everywhere: ['id' => int, 'price' => int, 'num' => int] (num = the couple slots the product gives).
 */
interface SeatCards
{
    /** the answers of sell() */
    public const SOLD = 'sold';

    public const NO_SUCH_PRODUCT = 'ware_not_found';

    public const OVER_MAXIMUM_SEATS = 'seats_over_maximum';

    public const OVER_MAXIMUM_DURATION = 'duration_over_maximum';

    public const NOT_ENOUGH_COINS = 'insufficient';

    /** the product is locked to a VIP level the user does not hold; the answer carries `level` */
    public const LEVEL_REQUIRED = 'level_required';

    /**
     * What the profile screen shows the user: the couple slots he holds now and the product that adds more (null when he holds the most).
     *
     * @return array{seats:int,product:array{id:int,price:int,num:int}|null}
     */
    public function held(int $userId, ?int $price = null): array;

    /** how many of the user's couple-slots cards have run out (the couples profile lists more couples for each) */
    public function expiredCount(int $userId): int;

    /**
     * Sell one couple-slots card product to the user: the price is taken and the card granted or renewed in one transaction.
     *
     * @return array{result:string,required?:int,available?:int,message?:string,level?:int} result is one of the constants above
     */
    public function sell(User $user, int $productId, ?int $price = null): array;
}
