<?php

namespace Modules\Invitation\Http\Controllers;

use App\Helpers\Common;
use App\helper\TryCatchHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Entities\UserEarnInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Invitation\Services\InvitationEarnings;
use Modules\Invitation\Services\InvitationRedeemer;
use App\Models\UserDevicesHistory;
use Modules\Invitation\Entities\InvitationRules;

/**
 * The invitation endpoints the app calls: the rules text, the invitees' earnings list, redeeming a code, and the
 * summary / extract of the invitation screen.
 */
class InvitationController extends Controller
{
    public function __construct(private InvitationEarnings $ledger, private InvitationRedeemer $redeemer)
    {
    }

    public function explain()
    {
        // one text, the reader's language with the default language's as the fallback
        $data = InvitationRules::textFor();

        return Common::apiResponse(true, '', $data, 200);
    }

    public function earnFromInvitation()
    {
        $userId = Auth::id();
        $data   = UserEarnInvitation::with("user:id,name,uid")->select("id", "user_id", "parent_id", "updated_at", "user_charge", "parent_percentage")->where("parent_id", $userId)->orderByDesc('created_at')->get();
        return Common::apiResponse(true, '', $data, 200);
    }

    public function addCode(Request $request)
    {
        if (self::isStopInvitationValid()) {
            return self::invitationFailure('stopped', 403);
        }

        $userId     = Auth::id();
        $userParent = $this->getUserByCode($request->code);

        if (!$this->isDeviceUniqueForUser($userId, Auth::user()->device_token)) {
            return self::invitationFailure('device_in_use', 403);
        }

        if (!$userParent) {
            return self::invitationFailure('user_not_found', 404);
        }

        if ($userParent->id === $userId) {
            return self::invitationFailure('self_code', 422);
        }

        // Ordered before the window check on purpose: a user who already redeemed a code
        // must hear that, not that his 48 hours are over.
        if (UserCodeInvitation::where('invited_id', $userId)->exists()) {
            return self::invitationFailure('already_registered', 409);
        }

        if (!$this->isInsideSignupWindow($userId)) {
            return self::invitationFailure('validation_failed', 422);
        }

        // The redeemer serialises on the invitee's users row, inside one transaction; it writes the link and pays nothing
        try {
            $this->redeemer->redeem($userParent->id, $userId, (string) $request->code);
        } catch (\Exception $e) {
            if ($e->getMessage() === 'already_invited') {
                return self::invitationFailure('already_registered', 409);
            }
            throw $e;
        }

        return Common::apiResponse(true, __('invitation::invitation.success'), [
            'reason' => 'success',
            'code'   => (string) $request->code,
        ], 200);
    }

    public function summary(Request $request)
    {
        return TryCatchHelper::handle(function () use ($request) {
            return $this->ledger->summary($request->user()->id);
        });
    }

    public function extract(Request $request)
    {
        return $this->ledgerReply(fn () => $this->ledger->extract($request->user()->id), 'extract');
    }

    /**
     * Extract answers with a sentence the app shows as-is: the coins paid on success, or why nothing
     * was paid (a refusal leaves as success=false, 422, with the same `data.status`).
     */
    private function ledgerReply(callable $run, string $kind)
    {
        $result = null;
        $reply = TryCatchHelper::handle(function () use ($run, &$result) {
            return $result = $run();
        });
        if ($result === null) {
            return $reply;
        }

        $status = $result['status'];
        if ($status === 'success') {
            return Common::apiResponse(true, __("invitation::invitation.{$kind}_success", ['coins' => (int) $result['claimed']]), $result, 200);
        }

        $key = $status === 'stopped' ? 'stopped' : "{$kind}_{$status}";
        return Common::apiResponse(false, __("invitation::invitation.{$key}", ['limit' => (int) ($result['withdrawal_limit'] ?? 0)]), $result, 422);
    }

    /**
     * Every rejection of a redeem attempt leaves through here, so the app gets
     * both halves of the answer: a sentence to show the user, and a stable
     * `data.reason` it can branch on without matching translated text.
     */
    private static function invitationFailure(string $reason, int $status)
    {
        return Common::apiResponse(false, __('invitation::invitation.' . $reason), ['reason' => $reason], $status);
    }

    private static function isStopInvitationValid()
    {
        return getSettingCash('invite_code') ?? 0;
    }

    /**
     * The code is the number the app shows its owner. The base knows what a typed number names (the ID; with the public-number add-on its
     * number too): `users.uid` is that add-on's column, so a server without it has none, and a lookup on the column alone found nobody.
     */
    private function getUserByCode(mixed $code): ?User
    {
        // mixed on purpose: a hand-built request (no code, an empty one, code[]=1) reaches the base lookup, which names nobody for what is not a number
        return User::query()->searchByUid($code)->first();
    }

    /** still inside the 48 hours after signing up */
    private function isInsideSignupWindow(int $userId): bool
    {
        return User::whereKey($userId)->first()->created_at->diffInHours(now()) <= 48;
    }

    private function isDeviceUniqueForUser(int $userId, ?string $deviceToken): bool
    {
        if (!$deviceToken) {
            return true;
        }

        return !UserDevicesHistory::where('device_token', $deviceToken)
            ->where('user_id', '!=', $userId)
            ->exists();
    }
}
