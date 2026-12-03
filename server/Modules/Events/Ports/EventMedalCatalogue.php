<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

/**
 * PORT (events -> medals): the medals the running events hand out as rewards, as the level rows the medals screen's "custom" tab
 * lists (weekly star, PK and charge-target rewards of type 'achievement'). The events feature builds them; the medals feature only
 * wraps them in its screen. With no events feature the default (NullEventMedalCatalogue) is an empty list, so the tab is empty.
 */
interface EventMedalCatalogue
{
    /**
     * @param  array<string,mixed>  $append  keys every row carries besides its own (the medals screen decides them)
     * @return list<array<string,mixed>>
     */
    public function levels(array $append): array;
}
