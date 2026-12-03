<?php

namespace Modules\Moment\Http\Controllers;

use App\Admin\Controllers\ToastsItsMessage;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentUserGift;
use Modules\Moment\Transformers\MomentGiftUserResource;

class MomentUserGiftsController extends Controller
{
    /**
     * A gift on a moment. The paid send (the charge, the ledger) is the gifts feature's, through the feed_gifts calls; the moment brings its own
     * row and its push. Without the gifts feature there is no gift to find: 404.
     */
    public function store(Request $request, $moment_id)
    {
        // The admin's emergency stop for every gift send (close_open_gifts), the same refusal the general send gives; a switch nobody wrote reads "stopped".
        if (Common::stopSwitch('close_open_gifts')) {
            return Common::apiResponse(false, __('Send gift stopped by admin'));
        }

        $data = $request;
        $user = $request->user();
        $giftId = $data['gift_id'];
        $moment = Moment::find($moment_id);
        if (!$moment) return Common::apiResponse(0, 'Moment does not exist or has been removed', null, 404);

        if (!$data['gift_id'] || !$data['num'])
            return Common::apiResponse(0, __('missing params'), $data->all());

        // the count is a whole number of 1 or more before anything is charged: an array, a fraction or text is refused here, not after the send
        $raw = $data['num'];
        if (! (is_int($raw) || (is_string($raw) && ctype_digit($raw))) || (int) $raw < 1) {
            return Common::apiResponse(0, 'The number of gifts cannot be less than 1', null, 422);
        }
        $number = (int) $raw;
        // the largest number the app and the JSON carry exactly (9e15); a longer digit string saturates (int) and lands here too
        if ($number > \Modules\Moment\Services\MomentGiftRecord::MAX_NUMBER) {
            return Common::apiResponse(0, __('moment::api_responses.giftNumberTooBig'), null, 422);
        }

        // A moment has one author, and the gift goes to them. The send is sized by `num` only: how many ids the client puts in `toUid`
        // is not how this surface finds its receiver ($moment->user is), so it never multiplies what the sender spends.
        // the same check the general send makes (MomentGiftRecord::receiver): not his own moment, no block between them
        $receivedUsers = \Modules\Moment\Services\MomentGiftRecord::receiver($user, (int) $moment->id);
        if (! $receivedUsers) {
            $own = \Modules\Moment\Services\MomentAccess::refusal((int) $user->id, (int) $moment->id) === \Modules\Moment\Services\MomentAccess::OWN;

            return Common::apiResponse(0, $own ? __('moment::api_responses.giftOwnMoment') : 'Moment does not exist or has been removed', null, $own ? 422 : 404);
        }

        $gift = \App\Support\FeatureCalls::call('feed_gifts.find', null, (int) $giftId);
        // no gift (or no gifts feature), and a lucky gift (type 6), which never rides the normal path: it would pay the author the plain percentage with no draw
        if (!$gift || (int) $gift->type === 6) {
            return Common::apiResponse(0, $gift ? __('moment::api_responses.giftNotFound') : 'Gift does not exist or has been removed', null, 404);
        }

        // price x number is held under 9e15 before any coin moves (intdiv, so the product itself is never formed past an int)
        if ((int) $gift->price > 0 && $number > intdiv(\Modules\Moment\Services\MomentGiftRecord::MAX_NUMBER, (int) $gift->price)) {
            return Common::apiResponse(0, __('moment::api_responses.giftTotalTooBig'), null, 422);
        }

        try {
            \App\Support\FeatureCalls::call('feed_gifts.send', null, $user, $gift, (int) $number, $data['type'], $receivedUsers, 'moment', (int) $moment_id, // attached only once the send is paid for: a send the sender could not afford never shows under the post
                fn ($sourceType) => \Modules\Moment\Services\MomentGiftRecord::write((int) $moment->id, (int) $gift->id, (int) $user->id, (int) $number, \Modules\Moment\Services\MomentGiftRecord::coinsOf($gift, (int) $number, $sourceType instanceof \BackedEnum ? (string) $sourceType->value : (string) $sourceType)), fn () => app(\Modules\Moment\Services\MomentNotifier::class)->gift($user, $gift, $receivedUsers, $moment_id), 'MomentNotifier::gift failed after a committed gift', ['user_id' => $user->id, 'moment_id' => $moment_id]);
        } catch (ToastsItsMessage $e) {
            // a refusal the sender is meant to read (not enough balance, a gift the sender may not send): its message, and the shortfall when it carries one
            if (property_exists($e, 'required')) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'data' => null, 'required' => $e->required, 'available' => $e->available, 'paginates' => null], 407);
            }

            return Common::apiResponse(0, $e->getMessage());
        }

        $to = $receivedUsers->name;

        return Common::apiResponse(1, "  {$number} x ارسل هدية  " . " قيمتها {$gift->price} " . " الى {$to}");
    }

    public function userGift($id)
    {
        // without the gifts feature there is no gift list to show, whatever rows an earlier install left
        if (! \App\Support\FeatureCalls::has('feed_gifts.find')) {
            return Common::apiResponse(1, 'successful', [], 200);
        }

        // whereHas('user'): rows whose gifting user was deleted are excluded from the
        // result: the resource reads the user, which is null when the gifting user was deleted.
        $momentsGift = MomentUserGift::selectRaw('user_id, moment_id, SUM(num) as num')
            ->where('moment_id', $id)
            ->whereHas('user')
            ->groupBy('user_id', 'moment_id')
            ->with(['user.profile'])
            ->get();

        return Common::apiResponse(1, 'successful', MomentGiftUserResource::collection($momentsGift), 200);
    }
}
