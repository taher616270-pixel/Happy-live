<?php

namespace Modules\Mall\Http\Resources;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Mall\Support\WareText;

class WareResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $title = WareText::of($this->resource, 'title');
        return [
            'id'        =>  $this->id,
            'name'      =>  WareText::of($this->resource, 'name'),
            'title'     =>  $title,
            $this->mergeWhen(\Modules\Mall\Support\StorePayment::open(), fn () => ['price' => $this->price ?: 0]),
            'color'     =>  $this->color ?: '',
            'expire'    =>  $this->expire == 0 ? 99999999 : $this->expire,
            'image'     =>  $this->show_img == null ? '' : $this->show_img,
            'img'       =>  $this->img1 == null ? '' : $this->img1,
            'svg'       =>  $this->img2 == null ? '' : $this->img2,
            'video'     =>  $this->img3  == null ? '' : $this->img3,
            'image_type' => $this->image_type ?? "",
            'type'       => $this->type,
            'key_json'  => $this->key_json,
            // the VIP level the product needs to be bought (0 = open to everyone): the card shows it before the user buys
            'vip_level' => (int) ($this->level ?: 0),
            'padding' => $this->when($this->type == 5, [
                'top'    => $this->top == 0 ?  20 : $this->top,
                'left'   => $this->left == 0 ?15: $this->left,
                'right'  => $this->right == 0 ? 15 : $this->right,
                'bottom' => $this->bottom == 0 ? 15 : $this->bottom,
            ]),

        ];
    }
}
