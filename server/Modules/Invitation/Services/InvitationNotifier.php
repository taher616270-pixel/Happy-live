<?php

namespace Modules\Invitation\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The push and in-app messages of this feature. Their events, texts, type and message type are declared in feature.json
 * (slots.notification_types): the admin edits the texts on the templates page, the user switches the type off in his notification
 * settings, and the base Notifier is the only sender (in the recipient's own language). sendSafely: the invitation or the charge that
 * sends one has already happened, so a failing notice is logged and never undoes it.
 */
class InvitationNotifier
{
    /** $user earned $amount coins as a commission on what a friend charged */
    public function UserEarnedInvitation(User $user, $amount): void
    {
        Notifier::sendSafely('invite_code.commission_earned', $user, ['coins' => $amount], ['data' => ['coins' => $amount]]);
    }
}
