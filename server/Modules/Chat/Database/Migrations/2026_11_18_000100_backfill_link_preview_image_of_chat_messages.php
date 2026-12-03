<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('chat_messages', 'link_preview') || ! Schema::hasColumn('chat_messages', 'link_preview_image')) {
            return;
        }

        $last = 0;
        while (true) {
            $rows = DB::table('chat_messages')
                ->whereNull('link_preview_image')->whereNotNull('link_preview')->where('id', '>', $last)
                ->orderBy('id')->limit(500)->get(['id', 'link_preview']);
            if ($rows->isEmpty()) {
                break;
            }
            foreach ($rows as $row) {
                $last = (int) $row->id;
                $card = json_decode((string) $row->link_preview, true);
                if (is_array($card) && isset($card['image']) && preg_match('~([0-9a-f]{40})\.jpg$~', (string) $card['image'], $name) === 1) {
                    DB::table('chat_messages')->where('id', $row->id)->whereNull('link_preview_image')->update(['link_preview_image' => $name[1]]);
                }
            }
        }

        Cache::forever('chat:link-preview:image-backfilled', true);
    }

    public function down(): void
    {
    }
};
