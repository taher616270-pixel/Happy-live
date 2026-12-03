<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait OpensChatSwitches
{
    protected function openChatSwitches(string ...$slugs): void
    {
        foreach ($slugs ?: ['chat', 'chat_groups'] as $slug) {
            DB::table('app_features')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $slug, 'name_ar' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            );
            Cache::forget('app_feature_status_' . $slug);
        }
        $this->giveTheChatItsPusherKeys();
    }

    /** The chat has no mode without Pusher: a test that goes through its routes has the keys, one that tests the refusal removes them. */
    protected function giveTheChatItsPusherKeys(): void
    {
        config([
            'broadcasting.connections.pusher.key' => 'qa-key',
            'broadcasting.connections.pusher.secret' => 'qa-secret',
            'broadcasting.connections.pusher.app_id' => '1',
            'broadcasting.connections.pusher.cluster' => 'eu',
        ]);
    }

    protected function requireTables(string ...$tables): void
    {
        foreach ($tables as $table) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                $this->markTestSkipped("needs the {$table} table of a feature the chat does not require");
            }
        }
    }

    protected function requireColumn(string $table, string $column): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn($table, $column)) {
            $this->markTestSkipped("needs {$table}.{$column}, which a feature the chat does not require adds");
        }
    }
}
