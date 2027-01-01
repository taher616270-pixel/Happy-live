<?php

namespace Modules\Vip\Http\Controllers\Api;

use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Modules\Vip\Services\Api\VipService;
use Modules\Vip\Http\Resources\OVipResource;
use Modules\Vip\Traits\HandlesApiExceptions;
use Modules\Vip\Http\Resources\OVipNewResource;
use Modules\Vip\Http\Resources\BackgroundResource;
use App\Services\UserCounterServices;



class VipController extends Controller
{
    use HandlesApiExceptions;

    public function __construct(private VipService $vipService) {}

    public function background()
    {
        $vips = $this->vipService->backgroundImage();

        return Common::apiResponse(
            true,
            'successfully fetched.',
            BackgroundResource::collection($vips)
        );
    }

    public function vipList()
    {
        $data = $this->vipService->vipList();
        request()->merge(['vipPrivileges' => $data['all_privileges']]);

        return Common::apiResponse(
            true,
            'VIP options loaded.',
            OVipResource::collection($data['o_vips'])
        );
    }
    public function vipUserList(Request $request)
    {
        $userId = $request->user()->id;
        $data = $this->vipService->vipUserList($userId);

        request()->merge(['vipPrivileges' => $data['all_privileges']]);

        return Common::apiResponse(
            true,
            'User VIPs fetched.',
            OVipNewResource::collection($data['o_vips'])
        );
    }

    public function buyVip(Request $request)
    {
        if (!$request->vip_id) {
            return Common::apiResponse(false, 'Missing vip_id', null, 422);
        }

        // a level id is a whole number: an array (vip_id[]=1) made find() answer a collection and the duration check die on it (a 500)
        $vipId = $request->vip_id;
        if (! is_int($vipId) && ! (is_string($vipId) && ctype_digit($vipId))) {
            return Common::apiResponse(false, __('api_responses.missing_params'), null, 422);
        }

        // #284: same cap and shape as BuyVipPercentageRequest::rules() (qty is
        // read by VipService::buyVip() the same way) - an unvalidated qty let
        // a negative value turn the debit into a credit before
        // decrementUserCoins()'s own guard closed that, and an unbounded
        // positive one still multiplies the charge to whatever a client sent.
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'qty' => 'nullable|integer|min:1|max:12',
            'to_user_id' => 'nullable|integer|min:1',
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(false, $validator->errors()->first(), $validator->errors(), 422);
        }

        // #420: refused before any coin moves - activation would clamp it and the buyer would pay for days never given.
        $vip = \Modules\Vip\Entities\OVip::find($request->vip_id);
        if ($vip && ($why = \Modules\Vip\Support\VipDuration::vipPurchaseRefusal($vip, $request->qty ?: 1))) {
            return Common::apiResponse(false, $why, null, 405);
        }

        return $this->wrap(function () use ($request) {
            // the aristocracy exp is credited inside the purchase transaction (VipService::buyVip, #806)
            [$user, $countWares] = $this->vipService->buyVip($request);
            (new UserCounterServices())->eventUser($user, 'mybag', $countWares);
            return Common::apiResponse(true, 'Done', null, 201);
        });
    }

    public function vip_use(Request $request)
    {
        if (!$request->vip_id) {
            return Common::apiResponse(false, __('api_responses.missing_params'), null, 422);
        }

        return $this->wrap(fn() => Common::apiResponse(true, 'Success', $this->vipService->userVip($request)));
    }

    public function vip_send(Request $request)
    {
        if (!$request->to_user_id || !$request->vip_id) {
            return Common::apiResponse(false, __('api_responses.missing_params'), null, 422);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), ['to_user_id' => 'integer|min:1', 'vip_id' => 'integer|min:1']);
        if ($validator->fails()) {
            return Common::apiResponse(false, $validator->errors()->first(), $validator->errors(), 422);
        }

        return $this->wrap(fn() => Common::apiResponse(true, 'Success', $this->vipService->sendVip($request)));
    }
    /** the VIP Settings screen: every registered privilege with its button, locked or not, and the level that unlocks it */
    public function settings(Request $request)
    {
        return Common::apiResponse(true, 'ok', app(\Modules\Vip\Services\VipSettings::class)->for($request->user()));
    }

    /** one privilege on or off (POST type, on) */
    public function settingsSwitch(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), ['type' => 'required|integer|min:1', 'on' => 'required|boolean']);
        if ($validator->fails()) {
            return Common::apiResponse(false, $validator->errors()->first(), $validator->errors(), 422);
        }
        $settings = app(\Modules\Vip\Services\VipSettings::class);
        $answer = $settings->switch($request->user(), (int) $request->input('type'), $request->boolean('on'));
        if ($answer !== 'ok') {
            return Common::apiResponse(false, __('vip::api.switch_' . $answer), null, $answer === 'unknown' ? 404 : 422);
        }
        $row = collect($settings->for($request->user())['privileges'])->firstWhere('type', (int) $request->input('type'));

        return Common::apiResponse(true, 'ok', $row);
    }

    /** the VIP gift history of the caller: ?direction=sent|received|all (default all), ?limit */
    public function gifts(Request $request)
    {
        $direction = in_array($request->query('direction'), ['sent', 'received'], true) ? $request->query('direction') : 'all';

        return Common::apiResponse(true, 'ok', \Modules\Vip\Support\VipGiftLog::history((int) $request->user()->id, $direction, (int) ($request->query('limit') ?: 50)));
    }

    /** the person a gift would go to, by the number people see and search by; answers the small id the send uses */
    public function recipient(Request $request)
    {
        // every "no such person" is the same 404 (missing, not an id, an array, banned): the lookup does not tell which accounts exist
        $raw = $request->query('number');
        $notFound = fn () => Common::apiResponse(false, __('vip::api_responses.notFound'), null, 404);
        // found by the number people see and search by (letters allowed), never by the internal id
        $user = \App\Support\Identity\GiftRecipient::find($raw);
        if (! $user) {
            return $notFound();
        }
        if ((int) $user->id === (int) $request->user()->id) {
            return Common::apiResponse(false, __('vip::api_responses.notSend'), null, 422);
        }
        // a banned account is answered as nobody (the lookup does not tell which accounts are banned); the send itself still refuses it with 422
        if (app(\App\Services\BanGuard::class)->accountBanned($user)) {
            return $notFound();
        }

        return Common::apiResponse(true, 'ok', ['user_id' => (int) $user->id, 'name' => (string) $user->name, 'number' => (string) $user->public_id, 'img' => (string) ($user->img_1 ?? '')]);
    }
}
