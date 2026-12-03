<?php

namespace Modules\Wallet\Support\ProfitSources;

use Carbon\CarbonInterface;

/**
 * A table that records the app's own share of coins a feature took (app_profit_coins): the gifts, the lucky gifts,
 * the games. The base's profit-logging command walks the registered sources and knows none of the tables by name.
 */
interface ProfitSource
{
    /** The table the rows live in; also the identity of the source (a second source for the same table replaces the first). */
    public function table(): string;

    /** The connection name the table lives on, or null for the default one. */
    public function connection(): ?string;

    /** The column that holds the user the profit is booked against. */
    public function userColumn(): string;

    /** The log type the profit is booked under (gift, lucky, game...). */
    public function type(): string;

    public function subType(): string;

    /**
     * The rows with a non-zero app_profit_coins inside [$from, $to] (a null end is open), each an object with
     * id, user_id (the value of userColumn), app_profit_coins, created_at and itemName ('' when it has none).
     *
     * @return iterable<object>
     */
    public function rows(?CarbonInterface $from, ?CarbonInterface $to): iterable;
}
