<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The last settings rows of the old colour system that nothing reads. app_primary_color, text_header_color and background_color were
     * the landing page's colours; it paints with the six palette colours now, so no code reads them. colors_updated_at and
     * color_setting_updated_at are read from the settings FILE (storage/app/settings.json: the app-check answer, the colours answer), never
     * from this table: the two migrations that moved the colours version wrote the table's copy beside the file's, and a copy nobody reads
     * only goes stale. Exact names only; the file is not touched, so no phone is told to fetch anything. It reads no application class.
     */
    private const KEYS = ['app_primary_color', 'text_header_color', 'background_color', 'colors_updated_at', 'color_setting_updated_at'];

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
