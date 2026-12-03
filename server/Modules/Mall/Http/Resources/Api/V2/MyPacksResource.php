<?php

namespace Modules\Mall\Http\Resources\Api\V2;

use Carbon\Carbon;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class MyPacksResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'get_type' => $this->get_type_name,
            'type' => $this->type_name,
            'target_id' => $this->target_id,
            'num' => $this->num,
            'expire' => $this->formatted_expire,   // a started pack: its end (a date); an unstarted one: its days, as it always was
            'days' => $this->days === null ? null : (int) $this->days,   // the whole duration, always (#696): the bag shows "30 days" until it is worn, then what is left
            'is_read' => $this->is_read,
            'created_at' => $this->created_at_formatted,
            'updated_at' => $this->updated_at,
            'sender_id' => $this->sender_id,
            'is_used' => (bool) $this->is_used,
            'use_num' => (int) $this->type === 12 ? null : $this->use_num,   // #696: the wabble has a duration, not a count
            'name' => $this->ware ? \Modules\Mall\Support\WareText::of($this->ware, 'name') : null,
            'show_img' => $this->ware?->show_img ?? '',
            'svg' => $this->ware?->img2 ?? '',
            'price' => $this->price ?? '',
            'price_item' => $this->price ?? '',
            'image_type' => $this->ware?->image_type ?? '',
            'is_dress' => $this->is_dress,
            'title' => $this->title_text,
            'color' => $this->resolved_color,
            'using' => $this->using,
            'sendable' => $this->isSendable(),   // the bag's Send button: exactly what POST send_pack accepts (Pack::scopeSendable)
            'vip_user_id' => $this->vip_user_id,
            // #700: true for an item of a VIP nobody switched on yet - putting it on switches the whole subscription on (the bag says so)
            'starts_vip' => $this->vip_user_id !== null
                && \App\Support\FeatureCalls::call('vip.never_activated', false, (int) $this->vip_user_id),
        ];
    }

}
