<?php

declare(strict_types=1);

namespace Modules\Gifts\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Gifts\Enums\GiftSourceType;
use Modules\Gifts\Exceptions\GiftNotSendableException;
use Modules\Gifts\Services\EloquentFeedGifts;
use Modules\Gifts\Services\FeedGiftSendService;
use Modules\Gifts\Services\GiftContext;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Support\GiftPlaces;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Support\InsufficientBalance;

/**
 * POST gifts/v2/send: one gift to one receiver at a place the gifts do not name.
 *
 * The body says where (`place` = the kind, `place_id`), what (`id`, `num`, `type`) and to whom (`toUid`). The kind is resolved from the
 * places the installed, open features registered (gift_place.<kind>, see GiftPlaces); a kind nobody owns, a place whose feature is closed
 * and a place that did not declare a `send_check` are all the same 404, before anything is priced. The place's own check decides whether
 * this sender may send there and to this receiver (a conversation both are in, a post that exists...). The money path is the one the
 * moments and reels use (FeedGiftSendService): the same lock order, the ban on the receiver, the charge, the ledger row.
 */
class PlaceGiftController extends Controller
{
    public function send(Request $request, UpdateUserWhenSendGift $updateUserWhenSendGift): JsonResponse
    {
        if (Common::stopSwitch('close_open_gifts')) {
            return Common::apiResponse(false, __('Send gift stopped by admin'));
        }

        $validator = Validator::make($request->all(), [
            'place' => ['required', 'string', 'max:40'],
            'place_id' => ['required', 'integer', 'min:1'],
            'id' => ['required', 'integer', 'min:1'],
            'toUid' => ['required', 'integer', 'min:1'],
            'num' => ['required', 'integer', 'min:1', 'max:100000'],
            'type' => ['nullable', 'string', 'max:20'],
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(false, __('api_responses.validation_error'), $validator->errors(), 422);
        }

        /** @var User $sender */
        $sender = $request->user();
        $kind = (string) $request->input('place');
        $placeId = (int) $request->input('place_id');
        $toUid = (int) $request->input('toUid');
        $number = (int) $request->input('num');

        $place = GiftPlaces::find($kind);
        if ($place === null || $place->sendCheck === null) {
            return Common::apiResponse(false, __('gifts::api.place_unknown'), null, 404);
        }

        if ($toUid === (int) $sender->id) {
            return Common::apiResponse(false, __('gifts::api.place_unknown'), null, 404);
        }
        $receiver = ($place->sendCheck)($sender, $placeId, $toUid);
        if (! $receiver instanceof User || (int) $receiver->id !== $toUid) {
            return Common::apiResponse(false, __('gifts::api.place_unknown'), null, 404);
        }

        $gift = (new EloquentFeedGifts())->find((int) $request->input('id'));
        // A lucky gift (type 6) has its own route and its draw; it never rides this one.
        if ($gift === null || (int) $gift->type === 6) {
            return Common::apiResponse(false, __('Gift does not exist or has been removed'), null, 404);
        }

        try {
            (new FeedGiftSendService())->send(
                $sender,
                $gift,
                $number,
                $request->input('type'),
                $receiver,
                fn ($sourceType) => GiftContext::at($kind, $placeId, coinSource: $sourceType === GiftSourceType::GIFT ? GiftSourceType::GIFT : null),
                $updateUserWhenSendGift,
                fn ($source) => $place->sendRecord === null
                    ? null
                    : ($place->sendRecord)($sender, $receiver, $placeId, $gift, $number, $source instanceof \BackedEnum ? (string) $source->value : (string) $source),
                fn () => $place->sendNotify === null ? null : ($place->sendNotify)($sender, $receiver, $placeId, $gift, $number),
                'A place notification failed after a committed gift',
                ['user_id' => $sender->id, 'place' => $kind, 'place_id' => $placeId],
            );
        } catch (NotInfMoneyException $e) {
            return InsufficientBalance::response($e->required, $e->available, $e->getMessage());
        } catch (GiftNotSendableException $e) {
            return Common::apiResponse(false, $e->getMessage(), null, 422);
        }

        return Common::apiResponse(true, __('gifts::api.sent_to', ['gift' => $gift->name, 'name' => $receiver->name]), [
            'id' => (int) $gift->id,
            'num' => $number,
            'to' => (int) $receiver->id,
        ], 200);
    }
}
