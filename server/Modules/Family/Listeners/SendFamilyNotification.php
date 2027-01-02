<?php

namespace Modules\Family\Listeners;

use Modules\Family\Events\FeatureNotificationRequested;
use Modules\Family\Services\FamilyNotifications;

/** Runs synchronously inside the base job that raised the event, so the timing is the one the job had when it called the sender itself. */
final class SendFamilyNotification
{
    public function handle(FeatureNotificationRequested $event): void
    {
        if ($event->feature !== 'families') {
            return;
        }

        match ($event->kind) {
            'level-upgrade' => FamilyNotifications::familyLevelUpgrade((int) ($event->payload['family_id'] ?? 0)),
            default => null,
        };
    }
}
