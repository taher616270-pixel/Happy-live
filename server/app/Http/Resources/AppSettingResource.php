<?php

namespace App\Http\Resources;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class AppSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $user = $this;

        return [
            'version' => [
                'android_version' => settings()->get('android_current_version'),
                'ios_version' => settings()->get('ios_current_version'),
                'huawei_version' => settings()->get('huawei_current_version'),
            ],
            // the keys of the features are added by them (slot)
            ...\App\Support\UserPayload::extras($this, 'app_setting', $this->resource),
            'shared_key' => Common::getConfig('shared') ?? '1234',
        ];
    }
}
