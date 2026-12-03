<?php

declare(strict_types=1);

namespace Modules\Profile\PersonalData\Events;

/** country.changed: a user's country was set, changed or cleared (from / to are the ids of the countries list, null = none). */
final class CountryChanged
{
    public function __construct(
        public readonly int $userId,
        public readonly ?int $from,
        public readonly ?int $to,
    ) {
    }
}
