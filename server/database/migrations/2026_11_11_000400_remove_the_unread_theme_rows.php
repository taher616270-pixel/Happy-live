<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Settings rows no code reads and no screen writes. The five panel-theme rows were planted by the install seeder as fallbacks of a theme
     * command that is gone (the panel wears the six palette_<role> colours); the background rows (the old picture, the ramp, the dark switch)
     * belong to a settings tab that was removed, and the settings save strips their posts. Exact names only: app_primary_color,
     * text_header_color and background_color are read by the landing page and stay with it. It reads no application class.
     */
    private const KEYS = [
        'primary_color', 'secondary_color', 'panel_text_color', 'box_background_color', 'table_background_color',
        'app_background', 'background_type', 'gradient_1', 'gradient_2', 'gradient_3', 'dark_mode',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->whereIn('key', self::KEYS)->delete();
        Cache::forget('all_settings');
    }

    public function down(): void
    {
    }
};
