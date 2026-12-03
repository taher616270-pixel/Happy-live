<?php

namespace Modules\PaymentGateways\Support;

use App\Services\Notifications\Notifier;
use App\Support\AfterCommit;

/**
 * The agent is told what the admin decided on his top-up or withdraw request (owner 2026-11-18). Sent after the verdict has committed: a failure of the notice is
 * logged and never undoes the verdict. The four events are declared by this feature (slots.notification_types, type agency_wallet: the user can switch them off and
 * the admin can edit the texts).
 */
final class AgencyRequestNotice
{
    public static function send(int $requesterId, string $kind, bool $approved, int $coins, ?string $reason = null): void
    {
        AfterCommit::guarded(function () use ($requesterId, $kind, $approved, $coins, $reason) {
            $event = 'payment_gateways.agency_' . ($kind === 'topup' ? 'topup' : 'withdraw') . '_' . ($approved ? 'approved' : 'rejected');
            Notifier::sendSafely($event, $requesterId, ['coins' => number_format($coins), 'reason' => (string) $reason]);
        }, 'agency request notice failed after a committed verdict', ['user_id' => $requesterId, 'kind' => $kind]);
    }
}
