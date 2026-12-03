<?php

namespace Modules\PaymentGateways\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A charger agency (a shipping agency that may sell coins) with its owner, as the charging screens list it: the agents picker of the charge agency add-on
 * and the agency list of the base charge screens (GeneralAgencyResource) show the same card, so it is one class (it was two, byte for byte).
 */
class ChargeAgentResource extends JsonResource
{
    public function toArray($request)
    {
        $user = $this->owner;
        $hasColor = $user && \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user->id, 18, true);
        $frame = $user ? \App\Support\FeatureCalls::call('mall.user_dress', '', @$user?->id, @$user?->dress_1, 4, 'img2', true) ?: \App\Support\FeatureCalls::call('mall.user_dress', '', @$user?->id, @$user?->dress_1, 4, 'img1', true) : '';

        return [
            'agency_id' => $this?->id ?? 0,
            'id' => $user->id ?? 0,
            'name' => $this->name ?? '',
            // the keys the installed features add about the agency's owner (none installed: none)
            ...\App\Support\UserPayload::extras($this, 'charge_agent_owner', $user),
            'image' => $this->img ?? '',
            'uid' => $user->uid ?? '',
            'owner_name' => @$user->name ?? '',
            'owner_image' => \App\Support\Avatar::of($user) ?? '',
            'payment_methods' => ChargeAgencyPaymentMethodResource::collection($this->paymentMethods),
            'frame' => $frame ?? '',
            'frame_id' => $frame != '' ? @$user->dress_1 : 0,
            'level' => $user?->total_sender_level ?? 0,
            'vip' => @$user->UserVip->level ?? 0,
            'charge_count' => $this->sender_charges_count ?? 0,
            ...\App\Support\UserIdFields::fields($user),
            'colored_name' => (fn ($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
            'status' => @$user->online,
        ];
    }
}
