<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Support;

use App\Services\Notifications\NotificationTemplates;

/** The notification rows feature:install and feature:upgrade plant from slots.notification_types. */
trait PlantsGamesNotifications
{
    private function plantGamesNotifications(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/feature.json'), true, 512, JSON_THROW_ON_ERROR);
        [$events, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'games_utd');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($events, 'games_utd');
    }
}
