<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Support\FeatureModels;
use App\Http\Controllers\Controller;
use Modules\PaymentGateways\Support\HostAgencies;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChargeAgencyInfoController extends Controller
{
    private function isAppAdmin($user): bool
    {
        $userId = $user?->id;
        if (! is_numeric($userId) || (int) $userId <= 0) {
            return false;
        }

        $admin = Admin::query()->where('app_id', (string) (int) $userId)->whereNull('deleted_at')->first();

        return $admin !== null && $admin->isRole('admin');
    }

    /**
     * Fields this endpoint refuses to carry, no matter who is calling.
     *
     * None of them is written by the code below - they are read out of the
     * request by ShippingAgency::boot():323,333, a saving hook that fires for
     * every caller of save(), so merely naming them in the body was enough:
     *
     *  - charge_agency         creates/deletes the charge_agencies row, i.e.
     *                          grants or revokes the PAID charging feature.
     *  - appear_charger_agency writes users.appear_charger_agency on the
     *                          agency's app_owner_id - a different account than
     *                          the caller - which is what lists that person to
     *                          every user in the app as a charger.
     *  - phone_code            the dial-code half of the agency's number.
     *
     * Both switches belong to the shipping admin grids
     * (AppearChargerAgencyController:301 and :307,
     * AppearChargerAgencyPortalTrait:344 and :350), and phone_code is a
     * declared hidden field on the host-agency admin form
     * (AgencyController:752). The hook keeps its legitimate panel callers; what
     * is removed here is the API's ability to reach it. Ownership alone would
     * not be enough: an owner setting charge_agency on their OWN agency passes
     * every tenancy check and still buys a paid feature for nothing.
     *
     * app_owner_id is on the list for a different reason - see update_info().
     */
    private const ADMIN_ONLY_FIELDS = [
        'charge_agency',
        'appear_charger_agency',
        'phone_code',
        'app_owner_id',
    ];

    public function get_info($agency = null)
    {

        $user = Auth::user();

        // the agency of the uri is read here, not bound by the router: the router binds before the `charging-agents` gate and would ask the missing table first
        $agency = $agency === null || $agency === '' ? new ShippingAgency() : ShippingAgency::findOrFail($agency);

        if (is_null($agency->id)){
            $agency = ShippingAgency::query()->with([])->whereAppOwnerId(@$user->id)->first();
        }
        
        if (is_null($agency)) {
            return Common::apiResponse(1, __("paymentgateways::api_responses.agency"), []);
        }
        $result = HostAgencies::card($agency);

        // #1249: the owner of a frozen agency opens it and is told so in words (200, never a 403 or a blank screen). Only the owner's
        // own block carries the flag: a visitor's view of an agency is unchanged.
        if ((string) $agency->app_owner_id === (string) $user?->id) {
            $frozen = (bool) $agency->is_frozen;
            $payload = $result->resolve();
            $payload['is_frozen'] = $frozen;
            $payload['frozen_message'] = $frozen ? __('paymentgateways::api_responses.shipping_agency_frozen') : null;

            return Common::apiResponse(1, $frozen ? __('paymentgateways::api_responses.shipping_agency_frozen') : '', $payload);
        }

        return Common::apiResponse(1, '', $result);
    }

    /**
     * The shipping-agency owner's edit screen: name, image, phone, the
     * countries they ship to and the payment gateways they accept.
     *
     * The agency is still resolved from the body, because that is the contract
     * the app already speaks, but the body no longer decides WHOSE agency it
     * is. Before this check, auth:sanctum was the only gate: any signed-in
     * account could name any agency id, of either type, and rewrite it -
     * rename it, repoint its phone, resync its countries and payment gateways,
     * and, worst of all, set app_owner_id to itself and simply take the agency.
     *
     * Who may write is not invented here. It is the rule the rest of the agency
     * surface already enforces:
     *
     *   AgencyService::update():390      if app_owner_id != caller, throw
     *                                    api_responses.agency_app_owner - the
     *                                    closest analogue write, owner only.
     *   AgencyService::editAgency():1315 resolves the agency from the session
     *                                    (ownAgency / agency_id), so it is
     *                                    owner-only by construction.
     *   get_info() above (line 25)       the READ half of THIS controller,
     *                                    which resolves the caller's agency by
     *                                    whereAppOwnerId(user id).
     *
     * Owner, therefore. agency_manger_id is not admitted, and since the owner
     * decision of 2026-09-18 (#100) it is no longer a key anywhere:
     * the agency owner check
     * derives the capability from app_owner_id alone, and the column is now a
     * mirror of that same owner - written by the agency manager mirror trait
     * and held there by chk_agencies_manager_is_owner - so admitting it would
     * grant precisely what the owner check on the next line already grants.
     * Even before that, the trait method queries Agency, which carries
     * HostAgencyScope (type = 1), so it cannot speak about a shipping agency at
     * all. isAppAdmin() is
     * admitted so platform tooling is not locked out; it is the same
     * app_id-based check the trait defines, and it fails closed.
     *
     * A vacant owner seat is app_owner_id NULL, never 0 (AgencyObserver), and
     * the empty() guard keeps a NULL seat from matching anybody. An unknown id
     * keeps answering "agency not found" rather than 403, so the status code
     * cannot be used to enumerate which ids exist.
     */
    public function update_info(Request $request)
    {
        $agency = ShippingAgency::query()->find($request->agency_id);
        if (!$agency) {
            $agency = HostAgencies::find((int) $request->agency_id);
            }
        if (!$agency) {

            return Common::apiResponse(1, __("paymentgateways::api_responses.agency_not_found"), []);
        }

        $user = $request->user();

        $isOwner = !empty($agency->app_owner_id)
            && (int) $agency->app_owner_id === (int) ($user->id ?? 0);

        if (!$isOwner && !$this->isAppAdmin($user)) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.agency_app_owner'), null, 403);
        }

        $this->forgetAdminOnlyFields($request);

        if ($request->has('phone')) {
            $agency->phone = $request->phone;
        }

        if ($request->has('image') && $request->file('image')) {
            $agency->img = Common::upload('agencies', $request->file('image'));
        }
        if ($request->has('name')) {
            $agency->name = $request->name;
        }

        $agency->save();
        $result = HostAgencies::card($agency);

        return Common::apiResponse(1, __('admin.update_succeeded'), $result);
    }

    /**
     * Take the administrative fields off the request before anything saves.
     *
     * The ShippingAgency hook reads request(), not the model, so dropping the
     * assignment would not have been enough - the value has to stop existing
     * for this request. All three bags are cleared because request()->has()
     * answers from all() (query string + input source), and the input source is
     * the JSON bag on a JSON body and the POST bag on a form body; the attacker
     * picks the encoding, so neither may be left behind.
     *
     * Only this route's own request object is touched, and only for the life of
     * this request, so the admin grids that legitimately send these keys are
     * unaffected.
     */
    private function forgetAdminOnlyFields(Request $request): void
    {
        foreach (self::ADMIN_ONLY_FIELDS as $field) {
            $request->query->remove($field);
            $request->request->remove($field);
            $request->json()->remove($field);
        }
    }
}
