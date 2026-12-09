<?php

namespace Modules\AgencyApp\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The push and in-app messages of this feature. Their events, texts, types and message types are declared in feature.json
 * (slots.notification_types): the admin edits the texts on the templates page, the user switches the type off in his notification
 * settings, and the base Notifier is the only sender (in the recipient's own language). sendSafely: the moment that sends one (an
 * acceptance, a carry that already paid) has happened, a failing notice is logged and never undoes it.
 */
class AgencyNotifier
{
    /** $user's request to join $agency was refused */
    public function rejectAgency($agency, User $user): void
    {
        $avatar = getDriverUrl() . '/' . \App\Support\Avatar::of($user);

        Notifier::sendSafely('agencies.join_rejected', $user, ['agency' => (string) $agency->name], [
            'icon' => $avatar,
            'data' => ['image' => $avatar, 'user_id' => $agency->app_owner_id],
        ]);
    }

    /** $user's request to create an agency was accepted */
    public function acceptRequestAgency(User $user): void
    {
        Notifier::sendSafely('agencies.creation_accepted', $user);
    }

    /** the remaining value of a closed month was added to $user's balance, as diamonds or as coins */
    public function remainingDiamonds(User $user, $type, $month, $amount): void
    {
        if ($type == 'diamonds') {
            Notifier::sendSafely('agencies.remaining_diamonds', $user, ['diamonds' => $amount, 'month' => $month]);

            return;
        }
        Notifier::sendSafely('agencies.remaining_coins', $user, ['coins' => $amount, 'month' => $month]);
    }

    /** $user's request to create an agency was refused */
    public function refuseRequestAgency(User $user): void
    {
        Notifier::sendSafely('agencies.creation_rejected', $user);
    }

    /** $user's request to join $agency was accepted */
    public function acceptAgencyApp($agency, User $user): void
    {
        Notifier::sendSafely('agencies.join_accepted', $user, ['agency' => (string) $agency->name], [
            'image' => $agency->img,
            'icon' => $agency->img,
            'data' => ['image' => $agency->img, 'agency_id' => $agency->id],
        ]);
    }

    /** $user asks to join $agency: its owner is told, in the owner's language */
    public function agencyJoinRequest($agency, User $user): void
    {
        $avatar = getDriverUrl() . '/' . \App\Support\Avatar::of($user);

        Notifier::sendSafely('agencies.join_request', (int) $agency->app_owner_id, ['user' => (string) $user->name, 'agency' => (string) $agency->name], [
            'icon' => $avatar,
            'data' => ['image' => $avatar, 'user_id' => $agency->app_owner_id],
        ]);
    }

    /** the host $userId achieved a new target of his agency this month */
    public function target(int $userId): void
    {
        $user = User::withoutProfileAppends()->where('id', $userId)->first();
        if (! $user) {
            return;
        }
        User::$withoutAppends = false;

        Notifier::sendSafely('agencies.target_achieved', $user, [
            'user' => (string) $user->name,
            'agency' => (string) $user->agency?->name,
            'earning' => (string) $user->salary,
        ], ['data' => ['user_id' => $user->id]]);
    }
}
