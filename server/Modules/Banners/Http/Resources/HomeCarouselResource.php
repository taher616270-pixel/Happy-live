<?php

namespace Modules\Banners\Http\Resources;

use App\Support\BannerEventTargets;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Banners\Services\BannerLinks;

class HomeCarouselResource extends JsonResource
{

    private function getUrl()
    {
        if ($this->type === 'link') {
            return BannerLinks::safeUrl($this->url);
        }

        // the link of an event banner is built by the feature that announced its kind; a kind nobody announces has none
        return BannerLinks::safeUrl(BannerEventTargets::urlFor((string) $this->event_type, $this->resource));
    }

    public function toArray($request)
    {
        [$avatar, $cpAvatar, $nameOne, $nameTwo] = \App\Support\FeatureCalls::call('event_spotlight.previous_winner_card', [null, null, '', ''], (string) $this->event_type);

        $data = [
            'id'         => $this->id,
            'img'        => $this->img ?? '',
            'type'       => $this->type ?? '',
            'url'        => $this->getUrl(),
            'avatar'     => $avatar ?? "avatars/g0lEsx7Joe.jpg",
            'event_type' => $this->event_type,
            'display_at' => @$this->display_at,
        ];

        if (! empty($this->country_ids)) {
            $data['countries'] = $this->country_list ?? [];
        }
        if (BannerEventTargets::carriesPair((string) $this->event_type)) {
            $data += [
                'cp_winner_name_one' => $nameOne,
                'cp_avatar_two'      => $cpAvatar ?? "avatars/g0lEsx7Joe.jpg",
                'cp_winner_name_two' => $nameTwo,
            ];
        }

        return $data;
    }
}
