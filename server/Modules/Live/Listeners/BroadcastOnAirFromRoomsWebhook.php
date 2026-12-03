<?php

declare(strict_types=1);

namespace Modules\Live\Listeners;

use Modules\Live\Events\LiveStreamWebhookReceived;
use Modules\VoiceRooms\Events\UtdStreamWebhookReceived;

/**
 * The engine sends every event of a project to one url, and on a server with voice rooms that url is the rooms' webhook. It tells what
 * concerns the broadcast through UtdStreamWebhookReceived; this listener raises the broadcast's own event for them, so everything that listens
 * to it (the on-air listener here, the PK add-on's) hears them exactly as it does on the broadcast's own url. A room name that is not a stream
 * id of this feature (every voice room) is ignored by the on-air listener, so a voice room's event never touches a broadcast. Both urls may
 * fire for one event: the listeners set flags (on air, ended) and write a battle by its id, and repeating either changes nothing.
 */
final class BroadcastOnAirFromRoomsWebhook
{
    public function handle(UtdStreamWebhookReceived $webhook): void
    {
        event(new LiveStreamWebhookReceived($webhook->name, $webhook->data));
    }
}
