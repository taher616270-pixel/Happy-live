<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * resources/lang changed two texts of the base: `success` reads «تم بنجاح» in Arabic (it is the reply of the API) and `uid` reads «UID» in English.
     * The importer keeps what the database holds, so a server that already imported the files keeps the old text. A row takes the new text only while it
     * still holds the OLD DEFAULT exactly (compared byte by byte: the column's collation would call «نجاح» and a spelling variant the same) and
     * was written by the file import. A text an administrator typed, or any other text, is not touched.
     */
    private const KIND_UI = 1;

    private const ORIGIN_FILE = 1;

    /** key => [language, the old default, the new text] */
    private const CHANGES = [
        ['success', 'ar', 'نجاح', 'تم بنجاح'],
        ['uid', 'en', 'Unique ID', 'UID'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            return;
        }

        $touched = [];
        foreach (self::CHANGES as [$key, $language, $old, $new]) {
            $keyIds = DB::table('translation_keys')
                ->where('kind', self::KIND_UI)->whereNull('namespace')->whereNull('group_name')
                ->whereRaw('BINARY key_text = ?', [$key])
                ->pluck('id')->all();
            if ($keyIds === []) {
                continue;
            }

            $changed = DB::table('translation_values')
                ->whereIn('key_id', $keyIds)->where('language_code', $language)
                ->where('origin', self::ORIGIN_FILE)
                ->whereRaw('BINARY `text` = ?', [$old])
                ->update(['text' => $new, 'updated_at' => now()]);

            if ($changed > 0) {
                $touched[$language] = true;
            }
        }

        // the words changed: raise the versions of the language so the next request builds its bundle again (what a publish does)
        if ($touched !== [] && Schema::hasTable('translation_versions')) {
            foreach (array_keys($touched) as $code) {
                foreach ([1, 2] as $scope) {
                    DB::table('translation_versions')->upsert(
                        [['language_code' => $code, 'scope' => $scope, 'version' => 1, 'updated_at' => now()]],
                        ['language_code', 'scope'],
                        ['version' => DB::raw('version + 1'), 'updated_at' => now()]
                    );
                    Cache::forget("i18n.ver.{$code}.{$scope}");
                }
            }
        }
    }

    public function down(): void
    {
        // the old texts were the defect; they are not put back
    }
};
