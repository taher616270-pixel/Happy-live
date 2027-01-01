<?php

namespace  Modules\Vip\Http\Resources;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\I18n\Translated;

class VipPrivilegeResource extends JsonResource
{
    public function toArray($request)
    {

        $ware = $this->item;
        return [
            'id' => $this->id,
            // #710: one vocabulary for the type's name (the store's vocabulary, asked through VipWares); the stored name only names a type the enum does not know
            'name' => app(\Modules\Vip\Contracts\VipWares::class)->typeLabel($this->type, Translated::of($this->resource, 'name')),
            'active' => $this->active,
            'type' => $this->type,
            "title" => Translated::of($this->resource, 'title'),
            "img1"=> $this->img1,
            "img2"=> $this->img2,
            'item' => ($ware ? app(\Modules\Vip\Contracts\VipWares::class)->resource($ware) : null) ?? new \stdClass(),
        ];
    }
}
