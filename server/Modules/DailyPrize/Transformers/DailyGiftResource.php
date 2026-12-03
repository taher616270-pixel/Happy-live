<?php

namespace Modules\DailyPrize\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\DailyPrize\Support\PrizeTypes;

class DailyGiftResource extends JsonResource
{
    public function toArray($request)
    {
        $type = (string) $this->gift_type;

        if ($type === 'coins') {
            return ['name' => __('dailyprize::api.daily_gift_coins_amount', ['count' => number_format((int) ($this->target ?? 0))]), 'image' => 'coin.png', 'amount' => (int) ($this->target ?? 0)];
        }

        $label = PrizeTypes::label($type, $this->target) ?? [];
        $name = $label['name'] ?? '';
        $days = PrizeTypes::hasDays($type) ? (int) ($this->expire ?? 0) : 0;

        return [
            'name' => $days === 0 ? $name : trans_choice('dailyprize::api.daily_gift_ware_for_days', $days, ['name' => $name]),
            'image' => $label['image'] ?? '',
        ];
    }
}
