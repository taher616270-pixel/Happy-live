<?php

declare(strict_types=1);

namespace Modules\RoomBoom\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;

/** Null companion of RoomBoomPresenter while the add-on package is absent. */
final class RoomBoomResource extends JsonResource
{
    public function toArray($request): array
    {
        return [];
    }
}
