<?php

namespace Modules\Profile\Http\Resources;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Carbon\Carbon;
use http\Client\Curl\User;
use Illuminate\Http\Resources\Json\JsonResource;

class MultiImageUserResource extends JsonResource
{
    public function toArray($request)
    {
        $data = [
            'id' => @$this->id, // both
            'img' => @$this->img ?? '',
        ];

        return $data;
    }
}
