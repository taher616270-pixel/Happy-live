<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VoiceRooms 1.5.185 shipped the key `Mine` as «غرفي» (the Naddy Star home's first tab). `Mine` is also the base key of the bottom «Me» tab («أنا»),
 * so with the feature on, that tab read «غرفي». The rooms tab now has its own key (`My rooms`); the base key goes back to the base's text.
 *
 * A row is moved only while it still holds «غرفي» exactly (compared byte by byte) and was written by the file import. A text an administrator
 * typed (any other origin) stays as it is, and so does any other text.
 */
return new class extends Migration
{
    private const KIND_UI = 1;

    private const ORIGIN_FILE = 1;

    public function up(): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            return;
        }

        $keyIds = DB::table('translation_keys')
            ->where('kind', self::KIND_UI)->whereNull('namespace')->whereNull('group_name')
            ->whereRaw('BINARY key_text = ?', ['Mine'])
            ->pluck('id')->all();
        if ($keyIds === []) {
            return;
        }

        $changed = DB::table('translation_values')
            ->whereIn('key_id', $keyIds)->where('language_code', 'ar')
            ->where('origin', self::ORIGIN_FILE)
            ->whereRaw('BINARY `text` = ?', ['غرفي'])
            ->update(['text' => 'أنا', 'updated_at' => now()]);

        if ($changed > 0 && Schema::hasTable('translation_versions')) {
            foreach ([1, 2] as $scope) {
                DB::table('translation_versions')->upsert(
                    [['language_code' => 'ar', 'scope' => $scope, 'version' => 1, 'updated_at' => now()]],
                    ['language_code', 'scope'],
                    ['version' => DB::raw('version + 1'), 'updated_at' => now()]
                );
                Cache::forget("i18n.ver.ar.{$scope}");
            }
        }
    }

    public function down(): void
    {
        // the wrong text was the defect; it is not put back
    }
};
