<?php

namespace Modules\Events\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One prize of a reward row, as the app lists it: "<days> days /<what>" and the picture. The row is any reward model that carries
 * `type` (ware, vip, badge, a medal, anything else = coins), `target`, `expire` and the relations `ware`, `vip`, `badge` and the
 * `medal()` reader (the events add-ons' prizes and the host levels' rewards both are).
 */
class RewardCardResource extends JsonResource
{
    public function toArray($request)
    {
        switch (\App\Support\FeatureCalls::call('medals.is_medal_type', false, $this->type) ? 'medal' : $this->type) {
            case "ware":
                $expire = $this->expire . ' days';
                $type = match ($this->ware?->type) {
                    6 => trans('Intro Frame'),
                    5 => trans('Bubble Frame'),
                    default => trans('Avatar Frame'),
                };
                $image = $this->ware?->show_img;
                break;

            case "vip":
                $expire = $this->expire . ' days';
                $type = $this->vip?->name;
                $image = $this->vip?->img;
                break;
            case "badge":
                $expire = $this->expire . ' days';
                $type = $this->badge?->name ?? '';
                $image = $this->badge?->images?->firstWhere('language', app()->getLocale())?->image ?? '';
                break;

            case "medal":
                $expire = $this->expire . ' days';
                $type = $this->medal()['name'] ?? '';
                $image = $this->medal()['image'] ?? '';
                break;
            default:
                $expire = $this->target;
                $type = "coins";
                $image = \Modules\Events\Support\EventPrizes::coinPicture();
                break;
        }

        $image = $image ?: '';
        return [
            'name'  => "{$expire} /{$type}",
            'image' => $image,
        ];
    }
}
