<?php

declare(strict_types=1);

namespace Modules\Invitation\Events;

/**
 * An invitee redeemed an inviter's code and the link between them is committed (manifest event `invite_code.invitation_accepted`, v1).
 * Dispatched once per link, after the transaction that wrote it committed, so a listener never sees a link that was rolled back.
 *
 * A listener's failure never undoes or fails the redeem (the redeemer reports it and carries on). Do not decide money from the
 * payload alone: read the link (user_code_invitations.invited_id = inviteeId) and key your own idempotency on inviteeId, one link per invitee.
 */
final class InvitationAccepted
{
    public function __construct(
        public readonly int $inviterId,
        public readonly int $inviteeId,
        public readonly string $code,
    ) {
    }
}
