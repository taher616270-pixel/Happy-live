<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Illuminate\Support\Collection;

/**
 * PORT-P10 - what the base needs to know about the coin-package gateways (the rows of payment_coins) without naming the
 * model or the feature behind it. The charging feature binds the real one from its provider; a base without it gets
 * NullCoinPackageCatalog (no gateway types, nothing to list, nothing to switch).
 *
 * Bind through the container, resolve with app(CoinPackageCatalog::class): a worker lives for thousands of requests, so
 * an implementation keeps no state.
 */
interface CoinPackageCatalog
{
    /**
     * Every gateway type name, sorted, repeats kept (one per row): the `method` values a recharge report may show.
     *
     * @return list<string>
     */
    public function types(): array;

    /**
     * The display title of each gateway type (`type` => `title`), ordered by type; when two rows share a type the later one's title wins.
     * A recharge report names a log by this title instead of the raw method.
     *
     * @return array<string,string>
     */
    public function titles(): array;

    /**
     * One row per gateway type (the first of each), the open ones first, each with its settings rows loaded. The elements
     * must stay objects with `type`, `status` and `settings`: the settings page hands them to its view as they are.
     *
     * @return Collection<int, object>
     */
    public function gatewayRows(): Collection;

    /** The type of the gateway row `$id`, or null when there is no such row. */
    public function typeOf(int|string $id): ?string;

    /** Sets the open/closed value of the gateway row `$id` as posted; a row that does not exist is left alone. */
    public function setStatus(int|string $id, mixed $status): void;
}
