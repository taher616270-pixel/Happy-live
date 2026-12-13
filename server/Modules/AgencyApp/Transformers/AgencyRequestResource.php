<?php

namespace Modules\AgencyApp\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;

class AgencyRequestResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'img' => $this->img,
            'phone' => $this->phone,
            'notice' => $this->notice,
            'contents' => $this->contents,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'owner' => $this->whenLoaded('owner', fn () => [
                'id' => $this->owner?->id,
                'uid' => $this->owner?->uid,
                'name' => $this->owner?->name,
            ]),
            // Identity documents (face_image_nationalId, back_image_nationalId, gmail)
            // are intentionally omitted from this bulk listing to avoid exposing
            // applicants' KYC data. Review them from the per-request detail flow.
            'additional_info' => $this->whenLoaded('additionalInfo', fn () => [
                'country' => $this->additionalInfo?->country,
                'apps' => $this->additionalInfo?->history_app_info,
                'requested_earning' => $this->additionalInfo?->salary,
                'host' => $this->additionalInfo?->host,
                'status' => $this->additionalInfo?->status,
            ]),
        ];
    }
}
