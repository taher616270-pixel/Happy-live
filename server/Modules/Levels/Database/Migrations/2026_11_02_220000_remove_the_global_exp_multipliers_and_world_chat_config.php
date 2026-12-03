<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * The owner decided the experience multiplier is per source (the exp sources table), not one global number for the sender and the receiver, and the world chat
 * is gone. The three config rows nobody reads any more are removed; their values are copied to a backup file first and `down` puts them back.
 */
return new class extends Migration
{
    private const NAMES = ['exp_sender_percentage', 'exp_received_percentage', 'send_world_chat'];

    public function up(): void
    {
        if (! Schema::hasTable('configs')) {
            return;
        }

        $rows = DB::table('configs')->whereIn('name', self::NAMES)->get();
        if ($rows->isEmpty()) {
            return;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/levels-removed-configs-' . now()->format('Ymd-His') . '.json';
        if (File::put($file, $rows->toJson(JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException('could not save the config rows before removing them');
        }

        DB::table('configs')->whereIn('name', self::NAMES)->delete();
        cache()->forget('exp_percentages');
        cache()->forget('all_configs');
    }

    public function down(): void
    {
        if (! Schema::hasTable('configs')) {
            return;
        }

        $saved = collect(File::glob(storage_path('app/backups/levels-removed-configs-*.json')))->sort()->last();
        $rows = $saved ? collect(json_decode(File::get($saved), true) ?: []) : collect();
        $byName = $rows->keyBy('name');

        foreach (self::NAMES as $name) {
            if (DB::table('configs')->where('name', $name)->exists()) {
                continue;
            }
            $row = $byName->get($name);
            DB::table('configs')->insert($row ? collect($row)->except('id')->all() : [
                'name' => $name, 'value' => $name === 'send_world_chat' ? '0' : '1', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        cache()->forget('exp_percentages');
        cache()->forget('all_configs');
    }
};
