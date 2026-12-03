<?php

namespace Modules\Wallet\Services;

use App\Models\User;
use App\Services\Notifications\Notifier;

/**
 * The messages of a withdrawal decision. Their events, texts, type and message type are declared in feature.json (slots.notification_types):
 * the admin edits the texts on the templates page, the user switches the type off in his notification settings, and the base Notifier is
 * the only sender (in the recipient's own language). sendSafely: the request is already approved or rejected (the money moved in the
 * transaction that came before), so a failing notice is logged and never undoes it. A user who was deleted meanwhile (null) gets nothing.
 */
class WithdrawalNotifier
{
    public function withdrawalApproved(?User $user, $amount): void
    {
        if ($user === null) {
            return;
        }

        Notifier::sendSafely('wallet.withdrawal_approved', $user, ['amount' => $amount], ['data' => ['type' => 'withdrawal-approved', 'amount' => $amount]]);
    }

    public function withdrawalRejected(?User $user, $amount): void
    {
        if ($user === null) {
            return;
        }

        Notifier::sendSafely('wallet.withdrawal_rejected', $user, ['amount' => $amount], ['data' => ['type' => 'withdrawal-rejected', 'amount' => $amount]]);
    }
}
