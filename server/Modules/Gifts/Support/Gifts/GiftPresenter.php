<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

/**
 * How the gifts feature shows its rows to the features that list them (the agencies' stars and heroes, the salary filter, the emoji
 * categories). They ask this port; the gifts feature answers with its own API resources, and a base without the feature answers with
 * empty lists. What comes back is serialised by the caller as it was when it held the resource itself (a paginated list keeps its
 * data/links/meta).
 */
interface GiftPresenter
{
    /** the senders (heroes) of gift-log rows */
    public function senders(iterable $logs): iterable;

    /** the receivers (stars) of gift-log rows */
    public function receivers(iterable $logs): iterable;

    /** the receivers of a kicked member's gift-log rows */
    public function receiversKicked(iterable $logs): iterable;

    /** gift categories (the emoji catalogue reuses the gift category shape) */
    public function categories(iterable $categories): iterable;
}
