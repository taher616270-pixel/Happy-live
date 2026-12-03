<?php

declare(strict_types=1);

namespace Modules\Mall\Contracts;

/**
 * PORT (bag): how the base asks for what a user holds in the bag when a list screen loads users, without naming the pack relations.
 * eager() answers the entries to put in a with([...]) array (spread them: `...app(BagItems::class)->eager('owner', BagItems::PACKS)`);
 * $path is the relation path of the user ('' = the query's own model is the user). The bag binds the real one from its provider;
 * a base without it gets NullBagItems: no entries, so the query loads nothing of the bag and nothing breaks.
 */
interface BagItems
{
    /** the packs the user wears, with their ware */
    public const WORN_WARE = 'worn_ware';

    /** what a user card draws: the worn frame / coloured name packs that are live, with the ware's look */
    public const CARD = 'card';

    /** the user's live packs */
    public const PACKS = 'packs';

    /** the user's live packs with their ware */
    public const PACKS_WARE = 'packs_ware';

    /** the packs the user wears, with their ware */
    public const ELIGIBLE = 'eligible';

    /** @return array<int|string, mixed> entries for Builder::with() (empty without the bag) */
    public function eager(string $path, string $shape): array;
}
