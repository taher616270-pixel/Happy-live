<?php

namespace Modules\Events\Transformers;
use App\Helpers\StorageHelper;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportEventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $path = \Modules\Events\Support\EventPrizes::image($this->reward);
        if (\App\Support\FeatureCalls::call('medals.is_medal_type', false, $this->reward->type)) {
            $path = $this->reward->target ?? '';
        }
        $target = \Modules\Events\Support\EventPrizes::label($this->reward)['name'] ?? '';
        return [
            'id' => $this->id,
            'winner' => [
                'id' => $this->winner->id ?? 0,
                'name' => $this->winner->name ?? '',
                'uid' => $this->winner->uid ?? 0,
                'image' => \App\Support\Avatar::of($this->winner) ?? '',
            ],
            'reward' => [
                'id'    => $this->reward->id ?? 0,
                'level' => $this->reward->level ?? 0,
                'type' => $this->reward->type ?? '',
                'gift' => $target,
                'image' => $path,
            ],

        ];
    }
}
