<?php

namespace Modules\Profile\PersonalData\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\LocalizedText;

class CountryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => @$this->id ?? 0,
            'name' => LocalizedText::of($this->resource, 'name') ?? '',
            'flag' => @$this->flag ?: '',
            'lang' => @$this->language ?: '',
            'phone_code' => @$this->phone_code ?: '',
            'iso' => @$this->iso ?: '',
        ];
    }
}
