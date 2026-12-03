<?php

namespace Modules\Mall\Http\Resources;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\LocalizedText;

class WareResourceAll extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'        =>  $this->id,
            'image'     =>  $this->show_img == null ? '' : $this->show_img,
            'img'       =>  @($this->img2 == null ? $this->img1 : $this->img2) ?? '',
            'image_type' => $this->image_type ?? "",
            'key_json'  => empty($this->key_json) ? (object)[] : $this->key_json,
        ];
    }
}
