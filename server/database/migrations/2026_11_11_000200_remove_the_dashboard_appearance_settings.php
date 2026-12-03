<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The panel wears the app's six colours (palette_<role>, Settings > App colors), so the twelve colours of the retired Dashboard Appearance
     * page have no screen, no save and no reader. Their rows go. It reads no application class.
     */
    private const KEYS = [
        'panel_accent', 'panel_accent_strong', 'panel_sidebar_bg', 'panel_sidebar_text', 'panel_app_bg', 'panel_surface',
        'panel_text', 'panel_text_muted', 'panel_border', 'panel_success', 'panel_danger', 'panel_warning',
    ];

    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', self::KEYS)->delete();
        }
    }

    public function down(): void
    {
    }
};
