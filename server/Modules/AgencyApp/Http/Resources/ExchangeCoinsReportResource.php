<?php

namespace Modules\AgencyApp\Http\Resources;

use Carbon\Carbon;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class ExchangeCoinsReportResource extends JsonResource
{

    public function toArray($request)
    {
        $user = $request->user();
        return [
            'id'          => $this->user_id,
            'uid'          => $user->uid,
            'diamonds'    => numToStringNew($this->diamonds),
            'value'       => $this->value,
            'operation_no' => (int)$this->operation_no,
            'created_at'  => Carbon::parse($this->created_at)->format('Y-m-d h:i:s A'),
            'coins' => $this->value,
            
        ];
    }
}
