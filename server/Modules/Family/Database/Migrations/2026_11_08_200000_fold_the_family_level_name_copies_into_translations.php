<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * family_levels.name and its twin family_levels.name_en held one family level's name in two languages. The family level form now has ONE box (the panel's default
 * language) and the other languages come from the translation system. The twin column STAYS for now (the readers that still use it move to
 * the translation system first; the column is dropped in a later release): the English translation of a name is written to the old column too
 * (FamilyServiceProvider, the legacy mirror), so those readers keep working.
 *
 * This only reads the twin into the translation system, and nothing is lost on the way:
 *   1. every row that has an English twin is copied whole (id, name, name_en) to f_families__level_names_backup_20261108;
 *   2. the twin becomes a translation value (language en) of the key content.family_levels.<id>.name (a value somebody already wrote is kept).
 *      When the panel's default language is English the bare column (written in Arabic until now) becomes the Arabic value and the column takes
 *      the English text, because the column is always the default language's copy;
 *   3. the copy is compared: every twin text must now have a value in the translation system; a text without one logs the step.
 * Safe to run any number of times, and on a database that never had the column.
 */
return new class extends Migration
{
    private const BACKUP = 'f_families__level_names_backup_20261108';

    // written out: the translation system's values on the day of this migration (a migration must not call application code)
    private const KIND_CONTENT = 2;
    private const SOURCE_CONTENT = 4;
    private const STATUS_ACTIVE = 1;
    private const ORIGIN_MANUAL = 2;

    public function up(): void
    {
        if (! Schema::hasTable('family_levels') || ! Schema::hasColumn('family_levels', 'name_en')) {
            return;
        }

        $this->backup();

        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            if (DB::table('family_levels')->whereNotNull('name_en')->where('name_en', '!=', '')->exists()) {
                Log::error('family_levels.name_en was not folded into translations: the translation tables are not there yet. Step: run php artisan feature:upgrade families again once they are.');
            }

            return;
        }

        $this->fold();

        $missing = $this->missing();
        if ($missing > 0) {
            Log::error("family_levels.name_en: {$missing} twin text(s) have no translation value. Step: look at " . self::BACKUP . ' and at translation_values (language en) of content.family_levels.<id>.name, then run php artisan feature:upgrade families again.');
        }
    }

    public function down(): void
    {
        // nothing: the twin column is untouched; the translations written here stay
    }

    private function backup(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('name')->nullable();
                $table->text('name_en')->nullable();
            });
        }

        $query = DB::table('family_levels')->select(['id', 'name', 'name_en'])
            ->whereNotNull('name_en')->where('name_en', '!=', '')
            ->whereNotIn('id', DB::table(self::BACKUP)->select('id'));

        DB::table(self::BACKUP)->insertUsing(['id', 'name', 'name_en'], $query);
    }

    private function defaultCode(): string
    {
        try {
            $first = null;
            foreach (DB::table('languages')->whereNull('deleted_at')->get(['code', 'is_enabled', 'is_default']) as $row) {
                if (! $row->is_enabled) {
                    continue;
                }
                if ($row->is_default) {
                    return (string) $row->code;
                }
                $first ??= (string) $row->code;
            }

            return $first ?? (string) config('app.locale');
        } catch (\Throwable) {
            return (string) config('app.locale');
        }
    }

    private function languageExists(string $code): bool
    {
        return Schema::hasTable('languages') && DB::table('languages')->where('code', $code)->exists();
    }

    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    private function keyText(int $levelId): string
    {
        return "content.family_levels.{$levelId}.name";
    }

    private function keyHash(int $levelId): string
    {
        return sha1('||' . $this->keyText($levelId));
    }

    /** the content key of one level name: created (insert-or-ignore) or its source brought up to date, then read back */
    private function ensureKey(int $levelId, string $sourceText): object
    {
        $hash = $this->keyHash($levelId);
        $sourceHash = sha1($this->normalize($sourceText));
        $now = now();

        DB::table('translation_keys')->insertOrIgnore([[
            'kind' => self::KIND_CONTENT, 'source' => self::SOURCE_CONTENT,
            'key_text' => $this->keyText($levelId), 'key_hash' => $hash,
            'ref_table' => 'family_levels', 'ref_id' => $levelId, 'ref_field' => 'name',
            'source_text' => $sourceText, 'source_hash' => $sourceHash,
            'feature_slug' => null, 'status' => self::STATUS_ACTIVE,
            'created_at' => $now, 'updated_at' => $now,
        ]]);

        $row = DB::table('translation_keys')->where('kind', self::KIND_CONTENT)->where('key_hash', $hash)->lockForUpdate()->first();

        if ($row->source_hash !== $sourceHash || (int) $row->status !== self::STATUS_ACTIVE) {
            DB::table('translation_keys')->where('id', $row->id)->update([
                'source_text' => $sourceText, 'source_hash' => $sourceHash, 'status' => self::STATUS_ACTIVE, 'updated_at' => $now,
            ]);
            $row->source_hash = $sourceHash;
        }

        return $row;
    }

    private function put(int $levelId, string $language, string $text, string $source): void
    {
        if ($text === '' || ! $this->languageExists($language)) {
            return;
        }
        $key = $this->ensureKey($levelId, $source);
        if (DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $language)->exists()) {
            return;   // a value somebody already wrote is the owner's: kept as it is
        }
        DB::table('translation_values')->insertOrIgnore([[
            'key_id' => $key->id, 'language_code' => $language, 'text' => $this->normalize($text),
            'origin' => self::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]]);
    }

    private function fold(): void
    {
        $default = $this->defaultCode();

        DB::table(self::BACKUP)->select(['id', 'name', 'name_en'])->orderBy('id')->chunkById(200, function ($rows) use ($default) {
            DB::transaction(function () use ($rows, $default) {
                foreach ($rows as $row) {
                    $english = trim((string) ($row->name_en ?? ''));
                    $old = trim((string) ($row->name ?? ''));
                    if ($english === '') {
                        continue;
                    }
                    // the column as it is NOW: a second run, or a name the admin typed after the first one, is never written over
                    $current = trim((string) DB::table('family_levels')->where('id', $row->id)->value('name'));
                    if ($default === 'en') {
                        // the column is the default language's copy: while it still holds the old text it takes the English; the old text becomes the ar value
                        if ($current === $old) {
                            DB::table('family_levels')->where('id', $row->id)->update(['name' => $english]);
                        }
                        $this->put((int) $row->id, 'ar', $old, $english);
                    } else {
                        if ($current === '') {
                            DB::table('family_levels')->where('id', $row->id)->update(['name' => $english]);
                            $current = $english;
                        }
                        $this->put((int) $row->id, 'en', $english, $current);
                    }
                }
            });
        });
    }

    private function missing(): int
    {
        $missing = 0;
        $default = $this->defaultCode();
        DB::table(self::BACKUP)->whereNotNull('name_en')->where('name_en', '!=', '')->orderBy('id')->chunkById(500, function ($rows) use (&$missing, $default) {
            foreach ($rows as $row) {
                $has = DB::table('translation_values as v')
                    ->join('translation_keys as k', 'k.id', '=', 'v.key_id')
                    ->where('k.kind', 2)->where('k.key_hash', $this->keyHash((int) $row->id))
                    ->where('v.language_code', 'en')->where('v.text', '!=', '')
                    ->exists();
                // the default language IS English: its text is the column's, there is no separate value to find
                $isDefaultColumn = $default === 'en' && trim((string) DB::table('family_levels')->where('id', $row->id)->value('name')) !== '';
                if (! $has && ! $isDefaultColumn) {
                    $missing++;
                }
            }
        });

        return $missing;
    }
};
