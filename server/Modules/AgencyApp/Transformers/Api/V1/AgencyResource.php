<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\V1\MiniUserResource;

/**
 * The shipping agency as GET /api/agencies/get-info/{agency?} returns it, and
 * nowhere else - Modules/SalaryTransaction/.../Api/AgencyController is the only
 * caller of this class, on both of its methods.
 *
 * That endpoint is two screens, not one, and they have different audiences:
 *
 *   no id   the OWNER's edit screen. charge_agency_screen.dart sends no route
 *           parameter and the controller resolves the agency by
 *           whereAppOwnerId, so the caller is the owner by construction. The
 *           screen writes name, image, phone, countries and payment gateways
 *           back through POST /api/agencies/update-info, so it needs all of
 *           them, plus the wallet.
 *
 *   with id a VISITOR looking at somebody else's agency. Four call sites in
 *           the app pass an id - card_shipping_agent.dart:23 (the charge /
 *           withdraw browse list), theme2_visitor_relation_tab.dart:78 (another
 *           user's profile), transaction_details_bottom_sheet.dart:169 (a
 *           transaction counterparty) and web_view_events.dart:455 (a deep
 *           link) - and every one of them opens
 *           ShowShippingAgency(agencyData: null, isProfile: true), which draws
 *           exactly four things: the agency image, its name, its id and its
 *           owner (name, uid, avatar).
 *
 * So the route is public by design and closing it would break a working browse
 * screen. What was not by design is that the visitor also received the agency's
 * WhatsApp number, its payment gateways, its shipping countries, its internal
 * notice and its url, for ANY shipping agency id, opted into the charger
 * listing or not. POST /api/agencies/search-agent already publishes owner
 * identity, gateways and countries - but only for agencies whose owner set
 * appear_charger_agency = 1, and it never publishes agencies.phone (it sends
 * users.phone of the owner). The rest had no second source.
 *
 * The split below is therefore drawn at what the visitor screen renders, not at
 * who may call the route. Read access is unchanged; the payload is not.
 *
 * Owner and nothing else, deliberately: the wallet block has been gated on
 * exactly this comparison since before the split, no admin screen consumes this
 * endpoint, and a panel account reading an agency has its own screens.
 */
class AgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // Left as the loose comparison it has always been: app_owner_id is a
        // string column on some rows. A vacant seat is NULL (AgencyObserver),
        // and auth()->id() is never null here - the route is behind
        // auth:sanctum - so an empty seat still matches nobody.
        $isOwner = $this->app_owner_id == auth()->id();
        // the dollars the agency's wallet can pay now (balance - cut - held for withdrawals not yet decided), read without a lock: a card never
        // waits on a payment holding the wallet row. Only the owner block shows it, so only the owner pays for the query
        $walletUsd = $isOwner ? (float) \Modules\AgencyApp\Services\AgencyWalletHelper::availableUsd((int) $this->id) : 0.0;

        $owner = new \stdClass();
        if ($request->user () && ($isOwner)){
            // $owner = new \stdClass();
            $owner = new MiniUserResource($request->user ());
        }else{
            $owner = new MiniUserResource($this->owner);
        }
        return[
            // The visitor screen: image, name, id, owner.
            'id' => $this->id ?? 0,
            'name' => $this->name ?? '',
            'img' => $this->img ?? '',
            'owner' => $owner ?? null,

            // The agency's own description and whether it is active - self
            // authored, and the host-agency twin (FilterAgencyResource, handed
            // to every user by POST /api/agencies/filter) publishes the same
            // pair already.
            'status' => $this->status ?? '',
            'contents' => $this->contents ?? '',

            // The owner's edit screen. phone is the WhatsApp number captured at
            // approval; payments and countries are the two pivots update-info
            // syncs; notice and url are back-office copy. None of the four
            // visitor call sites draws any of them.
            $this->mergeWhen($isOwner, [
                'phone' => $this->phone ?? '',
                'notice' => $this->notice ?? '',
                'url' => $this->url ?? '',
                'payments' => $this->AgencypaymentGateways ?? [],
                'countries' => $this->countries ?? [],
            ]),

            $this->mergeWhen($isOwner, [
                'dollar' => $this->salary ?? 0,
                'coins' => $this->coins ?? 0,
                // Not a flag: the app reads `salaryTransfer` as the agency's `usd`. It was the balance of the earnings hosts transferred to the agency
                // (the old withdrawal system's agency_earning_transfers); that transfer is gone with the old system (owner 11-13, no replacement),
                // so the agency's balance is its wallet's: the same dollars it withdraws through the withdrawal feature's `agency` kind.
                // `salaryTransfer` is an INT (floor, so the shown balance is never more than the real one): the published app parses it with
                // int.tryParse, which gave 0 for the string "42.00" this key used to carry (#519). The exact balance rides in the new key, a number
                // with two decimals. So the two are NOT equal when the balance has cents: 42.90 -> 42 and 42.9.
                'salaryTransfer' => (int) floor($walletUsd), // legacy-alias: published APKs read this name (phase 4)
                'earning_transfer_balance_usd' => round($walletUsd, 2),
            ]),
        ]
            ;
    }
}
