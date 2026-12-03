<?php

namespace Modules\VoiceRooms\Gifts\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Wallet\Support\InsufficientBalance;

/** POST gifts/send: a gift sent inside an audio room or a live (the only place the app sends a gift to the room's people from). */
class RoomGiftController extends Controller
{
    public function __construct(
        private GiftLogService $giftLogService,
    ) {
    }

    public function gift_queue_cp(Request $request, UpdateUserWhenSendGift $updateUserWhenSendGift)
    {
        if (Common::stopSwitch('close_open_gifts')) {
            return Common::apiResponse(0, __('Send gift stopped by admin'));
        }

        $validator = Validator::make($request->all(), [
            // a whole number: '12abc', '1.9', an array or 0 would otherwise be read as another gift's id by the casts below
            'id' => 'required|integer|min:1',
            'owner_id' => 'nullable',
            'toUid' => 'required',
            'num' => 'required|integer|min:1',
            'type' => 'nullable',
            'target' => 'nullable|in:room,stream',
            'place_id' => 'nullable|integer',
            'room_id' => 'prohibited',
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }

        try {
            $sent = $this->giftLogService->sendGift($request, $updateUserWhenSendGift);
        } catch (\Modules\Wallet\Exceptions\NotInfMoneyException $e) {
            // The empty-message bug this used to answer with (#277 item 2):
            // GiftPayment/UpdateUserWhenSendGift throw with no room to carry a
            // status, so this generic catch echoed getMessage() from a
            // `throw new NotInfMoneyException()` straight into the response -
            // "{"success":false,"message":""}" on a refused room gift.
            return InsufficientBalance::response($e->required, $e->available, $e->getMessage());
        } catch (\Throwable $e) {
            // A deadlock inside the send's own transaction: when the request already runs in a transaction (the idempotency guard's) Laravel cannot retry
            // the nested one, so it goes up to the guard, which rolls the whole request back and runs it again. Answered here it would be a refusal
            // of a gift nothing was wrong with.
            if (\DB::transactionLevel() > 0 && \App\Support\DeadlockError::is($e)) {
                throw $e;
            }
            // #380: sendGift()'s own refusals are a bare Exception or
            // GiftNotSendableException with a fixed, safe message. Anything
            // else (a QueryException, a TypeError, ...) is internal: written to the log and answered with the fixed message, never a bare 500.
            if (get_class($e) !== \Exception::class && !($e instanceof \Modules\Gifts\Exceptions\GiftNotSendableException)) {
                \Log::error('GiftLogController::sendGift failed', [
                    'class' => get_class($e),
                    'error' => $e->getMessage(),
                ]);
                return Common::apiResponse(false, __('api_responses.something_went_wrong'));
            }
            return Common::apiResponse(false, $e->getMessage());
        }

        if (!settings()->get('gift_send')) {
            settings()->set('gift_send', true);
        }
        $tpUsers = $request->toUid;
        $idsArray = explode(',', $tpUsers);

        $idsArray = array_map('intval', $idsArray);

        // frame_id ties this answer to the in-room `showGifts` frame the room is
        // about to receive. The sender draws nothing from this response; it arms
        // a watchdog on the id, and only draws the gift itself if that frame
        // never turns up. room_gift_price is what the watchdog shows in that
        // case, so a self-healed render still carries the room's real total.
        $data = [
            'ids'             => $idsArray,
            'frame_id'        => $sent['frame_id'],
            'client_nonce'    => $sent['client_nonce'] ?? null,
            'room_gift_price' => $sent['room_gift_price'],
        ];
        return Common::apiResponse(true, $sent['message'], $data);
    }
}
