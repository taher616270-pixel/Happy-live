<?php

namespace Modules\Invitation\Services;

use App\Models\User;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Events\InvitationAccepted;
use Illuminate\Support\Facades\DB;

/**
 * Writes the inviter<->invitee link, and nothing else: no coin moves and no reward row is written when a code is accepted
 * (the two fixed rewards were removed 11-16: fake accounts entering codes minted coins). The inviter earns only the commission
 * on what the invitee later charges.
 *
 * Serialised per INVITEE by the invitee's users row: the invitation row does not exist yet, so a locking read on it is a
 * gap lock (a deadlock between two unrelated invitees under REPEATABLE READ, and no lock at all under READ COMMITTED).
 * The existence check after the user lock is a plain read.
 */
class InvitationRedeemer
{
    /**
     * @throws \Exception 'already_invited' when the invitee has an inviter already
     */
    public function redeem(int $parentId, int $invitedId, string $code = ''): void
    {
        DB::transaction(function () use ($parentId, $invitedId, $code) {
            User::whereKey($invitedId)->lockForUpdate()->first();

            if (UserCodeInvitation::where('invited_id', $invitedId)->exists()) {
                throw new \Exception('already_invited');
            }

            UserCodeInvitation::create([
                'user_id'    => $parentId,
                'invited_id' => $invitedId,
            ]);

            // after the link is really committed (this may run inside a caller's transaction); a listener must not fail the redeem
            DB::afterCommit(function () use ($parentId, $invitedId, $code) {
                try {
                    event(new InvitationAccepted($parentId, $invitedId, $code));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        });
    }
}
