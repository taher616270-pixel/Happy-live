<?php

namespace Modules\Gifts\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\App;

class GiftCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $locale = App::getLocale();

        return [
            'id' => $this->id,
            'title' => $this->getLocalizedValue($this->title, $locale),
            'type' => $this->type,



        ];
    }

    private function getLocalizedValue($value, $locale)
    {
        // $value is cast to array in your model
        if (is_array($value)) {
            $own = $value[$locale] ?? null;
            if (is_string($own) && trim($own) !== '') {
                return $own;
            }

            // no text of the reader's language was written for this category: the default language's text is a key of the translation system, so the
            // tab is named in the language of the user when the system has it (the title of a tab is not left in English because the panel wrote it there)
            $base = \Modules\Gifts\Entities\GiftCategory::adminTitle($value);

            return $base === '' ? $base : (string) __($base);
        }

        return $value; // fallback if not array
    }
}
