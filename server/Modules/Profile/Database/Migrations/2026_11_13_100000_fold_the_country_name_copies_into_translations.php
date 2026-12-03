<?php

use App\Models\I18n\TranslationValue;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * countries.name (Arabic) and countries.e_name (English) held one country's name in two languages beside the `translations` map, which holds it
 * in every language. The Countries form now has ONE name box (the panel's default language) and the other languages come from the translation
 * system; the two old columns STAY for now as a mirror of their languages' entries (the owners of the features that still select them move to the
 * country catalogue first; the columns are dropped in a later release), and `e_name` answers with the reader's language in the API.
 *
 * This only moves what the two columns hold into the translation system, and nothing is lost on the way:
 *   1. every country is copied whole (id, name, e_name, translations) to f_profile__countries_names_backup_20261113;
 *   2. a language of `translations` takes the old column's text (ar <- name, en <- e_name) when it is empty or differs: the column is the later write;
 *   3. each country gets its translation key (content.countries.<id>.translations, the English text as source) and every other language of
 *      `translations` becomes a translation value of it (a value somebody already wrote on the translation page is kept);
 *   4. the copy is compared: every old column text must now be in `translations`; one that is not logs the step.
 * Safe to run any number of times, and on a database that never had the columns.
 */
return new class extends Migration
{
    private const BACKUP = 'f_profile__countries_names_backup_20261113';

    private const COLUMNS = ['name' => 'ar', 'e_name' => 'en'];

    public function up(): void
    {
        if (! Schema::hasTable('countries') || ! Schema::hasColumn('countries', 'translations')) {
            return;
        }

        $this->backup();
        $this->fillTranslations();

        if (Schema::hasTable('translation_keys') && Schema::hasTable('translation_values') && Schema::hasTable('languages')) {
            $this->fold();
        } elseif (DB::table('countries')->exists()) {
            Log::error('countries.translations were not folded into the translation system: its tables are not there yet. Step: run php artisan feature:upgrade profile again once they are.');
        }

        $missing = $this->missing();
        if ($missing > 0) {
            Log::error("countries.name / e_name: {$missing} name(s) are not in countries.translations. Step: look at " . self::BACKUP . ' and at countries.translations, then run php artisan feature:upgrade profile again.');
        }
    }

    public function down(): void
    {
        // nothing: the columns are untouched; the translations written here stay
    }

    private function backup(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('name')->nullable();
                $table->string('e_name')->nullable();
                $table->longText('translations')->nullable();
            });
        }

        $select = array_values(array_filter(['id', 'name', 'e_name', 'translations'], fn (string $c) => Schema::hasColumn('countries', $c)));
        DB::table(self::BACKUP)->insertUsing($select, DB::table('countries')->select($select)->whereNotIn('id', DB::table(self::BACKUP)->select('id')));
    }

    private function fillTranslations(): void
    {
        DB::table('countries')->select(['id', 'name', 'e_name', 'translations'])->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $map = json_decode((string) $row->translations, true);
                $map = is_array($map) ? $map : [];
                $before = $map;
                foreach (self::COLUMNS as $column => $language) {
                    $text = trim((string) ($row->{$column} ?? ''));
                    // the column is written by whoever still edits it, so when it differs from the entry it is the later write: it wins
                    if ($text !== '' && trim((string) ($map[$language] ?? '')) !== $text) {
                        $map[$language] = $text;
                    }
                }
                if ($map !== $before) {
                    DB::table('countries')->where('id', $row->id)->update(['translations' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
                }
            }
        }, 'id');
    }

    private function fold(): void
    {
        $codes = DB::table('languages')->whereNull('deleted_at')->pluck('code')->all();
        $source = TranslationText::SOURCE_LANGUAGE;

        DB::table('countries')->whereNotNull('translations')->select(['id', 'translations'])->orderBy('id')->chunkById(200, function ($rows) use ($codes, $source) {
            DB::transaction(function () use ($rows, $codes, $source) {
                foreach ($rows as $row) {
                    $map = json_decode((string) $row->translations, true);
                    $text = is_array($map) ? trim((string) ($map[$source] ?? '')) : '';
                    if ($text === '') {
                        continue;
                    }
                    $key = ContentKeys::ensure('countries', $row->id, 'translations', $text, 'profile');
                    foreach ($codes as $code) {
                        $value = is_string($map[$code] ?? null) ? trim($map[$code]) : '';
                        if ($code === $source || $value === '') {
                            continue;
                        }
                        // a value somebody already wrote on the translation page is the owner's: kept as it is
                        DB::table('translation_values')->insertOrIgnore([[
                            'key_id' => $key->id, 'language_code' => $code, 'text' => TranslationText::normalize($value),
                            'origin' => TranslationValue::ORIGIN_FILE, 'reviewed' => 1, 'quarantined' => 0,
                            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
                        ]]);
                    }
                }
            });
        }, 'id');
    }

    private function missing(): int
    {
        $missing = 0;
        DB::table(self::BACKUP)->orderBy('id')->chunkById(500, function ($rows) use (&$missing) {
            foreach ($rows as $row) {
                $now = json_decode((string) DB::table('countries')->where('id', $row->id)->value('translations'), true);
                foreach (self::COLUMNS as $column => $language) {
                    $old = trim((string) ($row->{$column} ?? ''));
                    if ($old !== '' && trim((string) (is_array($now) ? ($now[$language] ?? '') : '')) !== $old) {
                        $missing++;
                    }
                }
            }
        }, 'id');

        return $missing;
    }
};
