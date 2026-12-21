<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\AppFeatureService;

/**
 * The owner asked to expose every client feature already shipped in the web app.
 *
 * Open only switches belonging to client features/components present in the
 * committed Flutter web build. Do not create rows for absent modules, and do
 * not touch retired/server-only switches. No feature data, users, roles or
 * permissions are changed.
 */
return new class extends Migration {
    private const CLIENT_SWITCHES = [
        'account_switch',
        'advanced_login',
        'animated_media',
        'banners_splash',
        'chat',
        'daily_prize',
        'emoji',
        'events',
        'gifts',
        'levels',
        'live',
        'mall',
        'moments',
        'music',
        'payment_gateways',
        'profile',
        'ranking',
        'voice_rooms',
        'wallet',
        'word_filter',
        'themes',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('app_features')) {
            return;
        }

        // Existing rows are the owner's switches. This deployment request
        // explicitly asks to open all shipped client features; absent rows
        // remain absent and are handled by the feature registry's defaults.
        DB::table('app_features')
            ->whereIn('slug', self::CLIENT_SWITCHES)
            ->where('status', 0)
            ->update(['status' => 1, 'updated_at' => now()]);

        foreach (self::CLIENT_SWITCHES as $slug) {
            AppFeatureService::forgetStatus($slug);
        }
    }

    public function down(): void
    {
        // Deliberately do not close switches on rollback: preserve the owner's
        // current live settings and avoid unexpectedly hiding working features.
    }
};
