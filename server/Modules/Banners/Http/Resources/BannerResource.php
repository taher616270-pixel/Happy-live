<?php

namespace Modules\Banners\Http\Resources;

use App\Support\BannerEventTargets;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Banners\Services\BannerLinks;

class BannerResource extends JsonResource
{
    public function toArray($request)
    {
        [$avatar, $cpAvatar, $nameOne, $nameTwo] = ($this->is_active == 1) ? (\App\Support\FeatureCalls::call('event_spotlight.previous_winner_card', [null, null, '', ''], (string) $this->event_type) ?? "avatars/g0lEsx7Joe.jpg") : null;

        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'button_text' => $this->button_text,
            'image_url' => $this->image_url,
            'redirect_url' => $this->redirect_url === null ? null : BannerLinks::safeUrl($this->redirect_url),
            'publish_at' => $this->publish_at,
            'is_active' => (int)$this->is_active,
            'user_event_winner' =>  $avatar ?? "avatars/g0lEsx7Joe.jpg",
            'user_event_winner_two' => $cpAvatar ?? "avatars/g0lEsx7Joe.jpg",
            'event_type' => $this->event_type,
        ];

        if (BannerEventTargets::carriesPair((string) $this->event_type)) {
            $data['cp_winner_name_one'] = $nameOne ?? '';
            $data['cp_winner_name_two'] = $nameTwo ?? '';
        }

        return $data;
    }
}
