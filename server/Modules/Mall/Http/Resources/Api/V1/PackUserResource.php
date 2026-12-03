<?php

namespace Modules\Mall\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;

class PackUserResource extends JsonResource
{

    public function toArray($request)
    {
        $getTypeLabels = [
            1 => __('vip level automatic acquisition'),
            2 => __('activities'),
            3 => __('treasure box'),
            4 => __('purchase'),
            5 => __('background addition'),
        ];

        $typeLabels = [
            4  => __('Avatar Frame'),
            5  => __('Bubble Frame'),
            6  => __('Entering Special Effects'),
            10 => __('Icon'),
            11 => __('intro animation'),
            12 => __('ware_type_12'),
            13 => __('hide country'),
            18 => __('colored name'),
            19 => __('profile visitors hide in'),
            20 => __('hide last active'),
            22 => __('upload GIF image'),
        ];


        return [
          'id' => $this->id,
            'get_type' => $getTypeLabels[$this->get_type] ?? null,
            'type' => $typeLabels[$this->type] ?? null,
            'image' => optional($this->ware)->show_img ?? '',
            'expire' => $this->expire,
        ];
    }
}
