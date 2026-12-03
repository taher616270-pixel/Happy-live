<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Support\GiftPlace;
use Modules\Gifts\Support\GiftPlaces;

/**
 * Everything about a send that is not "who sent what to whom, how many".
 *
 * A send happens at a place, and the gifts know a place as a kind (a lower case word) and an id: nothing else. What a place books in
 * the ledger is what the place declared about itself ({@see GiftPlaces}); the extra gift_logs columns of one particular send (the
 * place's own, which the gifts do not know) travel in `$columns`. A new place is a registration in that place's own provider and a
 * call to {@see at()}; it is never a second send method here.
 */
final class GiftContext
{
    private function __construct(
        public readonly GiftPlace $place,
        public readonly int $placeId,
        /** gift_logs column => value, written on every row of the send besides the place id */
        public readonly array $columns,
        /** receiver id => cp id, for the receivers that are in a CP with the sender */
        public readonly array $cpIds,
        public readonly bool $isPk,
        public readonly bool $isPlay,
        public readonly ?GiftSourceType $coinSource,
        /**
         * Rewrite an untrusted total back to gift->price * number. True for a
         * normal send; false for a payout that deliberately pays a configured
         * share of the list price.
         */
        public readonly bool $enforcesListPrice,
        public readonly bool $feedsRankings,
        /**
         * Stable idempotency key. When set, the batch is written with
         * insertOrIgnore against the place's unique (batch key, receiver_id), so
         * a retried job writes zero duplicate rows.
         */
        public readonly ?string $batchKey,
    ) {}

    /**
     * A send at a place that is installed. Refused with a GiftNotSendableException when no installed feature owns `$kind`.
     *
     * @param array<string, mixed> $columns extra gift_logs columns of this send (the place's own)
     */
    public static function at(
        string $kind,
        int $placeId,
        array $columns = [],
        ?GiftSourceType $coinSource = null,
        bool $isPlay = false,
        bool $isPk = false,
        array $cpIds = [],
        bool $enforcesListPrice = true,
        bool $feedsRankings = false,
        ?string $batchKey = null,
    ): self {
        return self::build(GiftPlaces::resolve($kind), $placeId, $columns, $coinSource, $isPlay, $isPk, $cpIds, $enforcesListPrice, $feedsRankings, $batchKey);
    }

    public static function moment(int $momentId, bool $isPlay = false, ?GiftSourceType $coinSource = null): self
    {
        return self::build(new GiftPlace('moment', 'moent_id', false, 'moment', null), $momentId, [], $coinSource === GiftSourceType::GIFT ? GiftSourceType::GIFT : null, $isPlay, false, [], true, false, null);
    }

    public static function reel(int $realId, ?GiftSourceType $coinSource = null): self
    {
        return self::build(new GiftPlace('reel', 'real_id', false, 'reel', null), $realId, [], $coinSource === GiftSourceType::GIFT ? GiftSourceType::GIFT : null, false, false, [], true, false, null);
    }

    private static function build(
        GiftPlace $place,
        int $placeId,
        array $columns,
        ?GiftSourceType $coinSource,
        bool $isPlay,
        bool $isPk,
        array $cpIds,
        bool $enforcesListPrice,
        bool $feedsRankings,
        ?string $batchKey,
    ): self {
        return new self($place, $placeId, $columns, $cpIds, $isPk, $isPlay, $coinSource, $enforcesListPrice, $feedsRankings, $batchKey);
    }

    /**
     * A gift paid out of the bag is not a coin spend, so it books no diamonds.
     */
    public function logsDiamonds(): bool
    {
        return $this->coinSource !== GiftSourceType::GIFT;
    }
}
