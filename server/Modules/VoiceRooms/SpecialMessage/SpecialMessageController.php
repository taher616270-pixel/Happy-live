<?php

namespace Modules\VoiceRooms\SpecialMessage;

use Modules\Wallet\Support\InsufficientBalance;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use App\Helpers\Common;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The paid special message of a room (a part of the rooms: the broadcast has its own).
 */
class SpecialMessageController extends Controller
{
    /** the client's send key: optional (older apps send none), and when it is there it is a short plain token */
    private const KEY_PATTERN = '/^[A-Za-z0-9._:|-]{1,128}$/';

    public function send(SpecialMessageRequest $request, SpecialMessageService $service): JsonResponse
    {
        $clientKey = $request->header('Idempotency-Key');
        if ($clientKey !== null && preg_match(self::KEY_PATTERN, (string) $clientKey) !== 1) {
            return Common::apiResponse(false, 'Invalid Idempotency-Key', null, 400);
        }

        try {
            $service->send($request->user(), $request->validated(), $clientKey === null ? null : (string) $clientKey);
        } catch (NotInfMoneyException $e) {
            // The only business rejection (balance < special_message_coin): 407, in the unified shape.
            return InsufficientBalance::response($e->required, $e->available, $e->getMessage());
        } catch (IdempotencyKeyConflict) {
            // the same key already paid another price (the price changed between the two): a new attempt needs a new key
            return Common::apiResponse(false, 'Idempotency-Key already used', null, 409);
        } catch (Throwable $e) {
            // Any other failure is a server bug, not "not enough coins": do not disguise it as a silent 407.
            Log::error('special message send failed', [
                'room_id' => $request->validated()['room_id'] ?? null,
                'user_id' => $request->user()?->id,
                'error'   => $e->getMessage(),
            ]);

            return Common::apiResponse(false, 'Something went wrong', null, 500);
        }

        return Common::apiResponse(true, 'Special message Done', null, 200);
    }
}
