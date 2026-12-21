<?php

namespace Modules\GamesUtd\Http\Resources;


use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\I18n\Translated;

class AllGameResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'      =>  $this->id,
            'custom_id' => (string) ($this->custom_id ?? ''),
            'name'      => Translated::of($this->resource, 'name'),
            'image'     => @$this->image ?? '',
            'url'       => @$this->url ?? '',
            'high_safety' => (intval(@$this->height_image) ?? 0),
            'high' => intval($this->screen_mode == 1 ? (floatval($this->height ?? 0)) : null),
            'screen_mode' => @$this->screen_mode,
            'mini_url'  => $this->miniLink(),
            'is_hot' => 0,
            'type' => (int) ($this->type ?? 0),
        ];
    }

    /**
     * The link the app plays in its mini sheet, by the panel's screen mode: the half link or the HD half link, each
     * falling back on the other. Empty for Full Screen and when neither link is set.
     */
    private function miniLink(): string
    {
        $half = (string) ($this->mini_url ?? '');
        $hd = (string) ($this->hd_url ?? '');

        return match ((int) $this->screen_mode) {
            0 => $half !== '' ? $half : $hd,
            2 => $hd !== '' ? $hd : $half,
            default => '',
        };
    }
}
