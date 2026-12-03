<?php

namespace Modules\DailyPrize\Contracts;

/**
 * Pays one prize (coins, VIP, ware, special id or badge) to a user. The daily prize pays its own prizes through it,
 * and so does the daily tasks add-on: a task reward is the same prize, paid by the same code, never by a copy of it.
 */
interface GrantsPrize
{
    /**
     * @param  string  $type    coins|vip|ware|special_id|badge (anything else pays nothing, as before)
     * @param  mixed   $target  coins: the amount; vip/ware/special_id/badge: the id of the thing
     * @param  mixed   $expire  a NUMBER OF DAYS the prize lasts (not a date)
     */
    public function grant(mixed $type, $user, mixed $target, mixed $expire): void;
}
