<?php

namespace Modules\Emoji\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

class EmojiCategoryResource extends JsonResource
{
    public function toArray($request)
    {
        $title = $this->title;
        if (is_array($title)) {
            $locale = App::getLocale();
            $title = $title[$locale] ?? ($title['en'] ?? '');
        }

        return [
            'id' => $this->id,
            'title' => $title,
            'type' => $this->type,
        ];
    }
}
