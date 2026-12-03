<?php

namespace Modules\Chat\Support\LinkPreview;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class BackfillLinkPreviewImage
{
    public const DONE_KEY = 'chat:link-preview:image-backfilled';

    public const CHUNK = 500;

    public static function done(): bool
    {
        return (bool) Cache::get(self::DONE_KEY, false);
    }

    public static function run(?float $deadline = null): bool
    {
        $last = 0;
        while (true) {
            $rows = DB::table('chat_messages')
                ->whereNull('link_preview_image')->whereNotNull('link_preview')->where('id', '>', $last)
                ->orderBy('id')->limit(self::CHUNK)->get(['id', 'link_preview']);
            if ($rows->isEmpty()) {
                break;
            }
            foreach ($rows as $row) {
                $last = (int) $row->id;
                $hash = LinkPreviews::imageHash(json_decode((string) $row->link_preview, true) ?: null);
                if ($hash !== null) {
                    DB::table('chat_messages')->where('id', $row->id)->whereNull('link_preview_image')->update(['link_preview_image' => $hash]);
                }
            }
            if ($deadline !== null && microtime(true) >= $deadline) {
                return false;
            }
        }

        Cache::forever(self::DONE_KEY, true);

        return true;
    }
}
