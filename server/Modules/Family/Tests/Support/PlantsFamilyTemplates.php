<?php

namespace Modules\Family\Tests\Support;

use App\Services\Notifications\NotificationTemplates;
use Modules\Family\Providers\FamilyServiceProvider;

/**
 * Plants the notification templates the feature declares (slots.notification_types of its feature.json), as the installer does:
 * the families' sends go through Notifier::send, which needs the row of each event.
 */
trait PlantsFamilyTemplates
{
    private function plantFamilyTemplates(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Family/feature.json')), true);
        [$definitions] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'], 'families');
        NotificationTemplates::plant($definitions, 'families');
        FamilyServiceProvider::registerNotificationTypes();
    }
}
