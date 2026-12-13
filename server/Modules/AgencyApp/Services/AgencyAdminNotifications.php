<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;
use Modules\AgencyApp\Entities\Agency;

/**
 * The push and the official message a person gets when an agency makes him one of its admins or takes it back. The two events
 * (agencies.admin_added, agencies.admin_removed) are declared in feature.json (slots.notification_types); the base Notifier sends them.
 */
final class AgencyAdminNotifications
{
    public static function added(int|string $agencyId, User $user): void
    {
        $agency = Agency::find($agencyId);

        Notifier::sendSafely('agencies.admin_added', $user, ['agency' => (string) $agency->name], self::options($agency));
    }

    public static function removed(int|string $agencyId, User $user): void
    {
        $agency = Agency::find($agencyId);

        Notifier::sendSafely('agencies.admin_removed', $user, ['agency' => (string) $agency->name], self::options($agency));
    }

    private static function options(Agency $agency): array
    {
        return [
            'image' => $agency->img,
            'icon' => $agency->img,
            'data' => ['image' => $agency->img, 'agency_id' => $agency->id],
        ];
    }
}
