<?php

namespace Modules\Events\Services;

use Modules\Events\Ports\EventSpotlight;
use Modules\Events\Support\EventSpotlightSources;

/**
 * The events side of the EventSpotlight port. Each kind of event answers for itself (EventSpotlightSources, registered by the add-on of
 * that kind); a kind whose add-on is not installed answers the empty card.
 */
class EventSpotlightService implements EventSpotlight
{
    public function previousWinnerCard(string $eventType): array
    {
        return EventSpotlightSources::answer($eventType);
    }
}
