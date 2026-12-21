<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keep an already-populated voice-room installation visible in the app.
 *
 * The earlier switch migration intentionally left an existing app_features row
 * untouched. On installations where that row was created CLOSED during feature
 * installation, the web client receives voice_rooms.enabled=false and hides the
 * existing Rooms tab. If real room records exist, this installation is not a
 * fresh setup: open only this feature switch. Room data and all other switches
 * remain untouched.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('app_features') || ! Schema::hasTable('rooms')) {
            return;
        }

        if (! DB::table('rooms')->exists()) {
            return;
        }

        DB::table('app_features')
            ->where('slug', 'voice_rooms')
            ->where('status', 0)
            ->update(['status' => 1, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Do not close the owner's live feature switch on rollback.
    }
};
