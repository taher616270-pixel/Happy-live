<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

/**
 * PORT (events): the previous winner shown on a home banner/carousel card of an event.
 *
 * `$eventType`: pk_event | weekly_star | charge_event | weekly_cp. Returns [avatar, avatar of the second CP member,
 * name of the first, name of the second]; avatars are null and names '' when there is no winner or no such event.
 * The default (NullEventSpotlight) is [null, null, '', ''].
 */
interface EventSpotlight
{
    /** @return array{0: ?string, 1: ?string, 2: string, 3: string} */
    public function previousWinnerCard(string $eventType): array;
}
