<?php

namespace Modules\Wallet\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use App\Support\LocalizedText;

/** One withdraw method as WithdrawMethods gives it (a plain array; a model of the gateways feature is accepted too). */
class WithdrawTypeResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $method = is_array($this->resource) ? $this->resource : $this->resource->toArray();
        // the withdraw methods this user has already connected, as the installed features say; none installed: none connected
        $userPayments = ($asking = Auth::user()) ? \App\Support\UserPayload::value($this, 'connected_withdraw_methods', $asking, []) : [];

        return [
            'id' => $method['id'],
            'name' => LocalizedText::of((object) $method, 'name') ?? '',
            'image' => $method['image'] ?? null,
            'min_value' => $method['min_value'] ?? null,
            'fields' => collect($method['fields'] ?? [])->map(fn ($f) => [
                'id'       => $f['id'],
                'name'     => LocalizedText::of((object) $f, 'name'),
                'type'     => $f['type'],
                'validate' => $f['validate'] ?? null,
            ])->values(),
            'is_conected' => in_array($method['id'], $userPayments),
        ];
    }
}
