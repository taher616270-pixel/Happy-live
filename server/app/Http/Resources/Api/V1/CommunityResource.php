<?php

namespace App\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Carbon\Carbon;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\LocalizedText;


class CommunityResource extends JsonResource
{
    public function toArray($request)
{
    // communities.title is the English text, title_ar the Arabic one.
    $title = LocalizedText::of($this->resource, 'title', baseLocale: 'en');
    // a row written with no title (older rows, or a text that filled to nothing) shows its body: an inbox row is never untitled
    if (trim((string) $title) === '') {
        $title = (string) $this->content;
    }

    return [
        'id' => $this->id,
        'title' => $title,
        // Some rows hold an absolute URL instead of the relative path this
        // field has always carried; the installed app prefixes the storage base
        // itself, so those render doubled and 404. Normalised on read, never
        // rewritten, so the wire format is unchanged for every healthy row.
        'img' => StorageHelper::relative($this->img),
        'user_id' => $this->user_id,
        'content' => $this->content,
        'type' => $this->type,
        'sub_type' => $this->sub_type,
        'url' => $this->url,
        'from_user_id' =>$this->from_user_id,
        'created_at' => Carbon::parse($this->created_at)->setTimezone($request->hasHeader('tz') ? $request->header()['tz'][0] : 'UTC')->format('Y-m-d H:i:s') ?? '',
        
        'updated_at' => $this->updated_at,
        // added for the notifications inbox (an old app ignores them): the user's own state of this message
        ...(array_key_exists('read_at', $this->resource->getAttributes()) ? [
            'is_read' => $this->read_at !== null,
            'read_at' => $this->read_at,
            'notification_type' => $this->notification_type,
            // what the row is about, for the app to route it (a friend request shows Accept / Decline): the event key and the data the push carried; a row
            // written before has neither (null kind, empty map). `data` is always a map.
            'kind' => $this->kind ?? null,
            'data' => (object) (is_array($this->data ?? null) ? $this->data : []),
        ] : []),
    ];
}
}
