<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateOfflineUsers extends Command
{
    protected $signature = 'users:update-offline';
    protected $description = '';

    public function handle()
    {
        $threshold = \App\Support\OnlineNow::since();

        $ids = DB::table('users')
            ->where('online', true)
            ->where(function ($q) use ($threshold) {
                $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $threshold);
            })
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        foreach ($ids->chunk(100) as $chunk) {
            DB::table('users')
                ->whereIn('id', $chunk)
                ->update(['online' => false, 'updated_at' => now()]);
        }
    }
}
