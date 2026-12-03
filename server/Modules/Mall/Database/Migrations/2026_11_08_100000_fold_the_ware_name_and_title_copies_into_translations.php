<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * wares.name / wares.title and their twins wares.name_en / wares.title_en held one product's text in two languages. The product form now has ONE box
 * for each (the panel's default language) and the other languages come from the translation system. The twin columns STAY for now (the owners of
 * the features that still read them move to the translation system first; the columns are dropped in a later release): the English translation
 * of a name or title is written to the old column too (MallServiceProvider::registerWareHooks), so those readers keep working.
 *
 * This only reads the twins into the translation system, and nothing is lost on the way. A product is folded ONCE: the row that is in the backup
 * table has been folded, and a later run never touches it again (an admin may have changed its name, written its title or translated it since,
 * and that work stays as it is). For every product that is not in the backup yet, in ONE transaction per batch:
 *   1. the row is copied whole (id, name, name_en, title, title_en) to f_mall__wares_name_title_backup_20261108;
 *   2. each twin becomes a translation value (language en) of the key content.wares.<id>.name / .title, read from the CURRENT row (a value somebody
 *      already wrote is kept). When the panel's default language is English the bare column (written in Arabic until now) becomes the Arabic value
 *      and the column takes the English text, because the column is always the default language's copy.
 * Then the copies are compared: every twin text must have a value in the translation system; a text without one logs the step.
 * Safe to run any number of times, and on a database that never had the columns.
 */
return new class extends Migration
{
    private const BACKUP = 'f_mall__wares_name_title_backup_20261108';

    /** @var array<string, string> twin column => the field it is the English copy of */
    private const TWINS = ['name_en' => 'name', 'title_en' => 'title'];

    public function up(): void
    {
        if (! Schema::hasTable('wares')) {
            return;
        }
        $twins = array_values(array_filter(array_keys(self::TWINS), fn (string $c) => Schema::hasColumn('wares', $c)));
        if ($twins === []) {
            return;
        }

        $this->ensureBackupTable();

        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            if ($this->hasText($twins)) {
                Log::error('wares.name_en / title_en were not folded into translations: the translation tables are not there yet. Step: run php artisan feature:upgrade mall again once they are.');
            }

            return;
        }

        $this->foldWhatIsNotFoldedYet($twins);

        $missing = $this->missing($twins);
        if ($missing > 0) {
            Log::error("wares.name_en / title_en: {$missing} twin text(s) have no translation value. Step: look at " . self::BACKUP . ' and at translation_values (language en) of content.wares.<id>.name / .title, then run php artisan feature:upgrade mall again.');
        }
    }

    public function down(): void
    {
        // nothing: the twin columns are untouched; the translations written here stay
    }

    private function ensureBackupTable(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('name')->nullable();
                $table->text('name_en')->nullable();
                $table->text('title')->nullable();
                $table->text('title_en')->nullable();
            });
        }
    }

    private function foldWhatIsNotFoldedYet(array $twins): void
    {
        $select = array_values(array_filter(['id', 'name', 'name_en', 'title', 'title_en'], fn (string $c) => Schema::hasColumn('wares', $c)));
        $default = $this->defaultCode();

        DB::table('wares')->select($select)
            ->where(function ($q) use ($twins) {
                foreach ($twins as $column) {
                    $q->orWhere(fn ($w) => $w->whereNotNull($column)->where($column, '!=', ''));
                }
            })
            ->whereNotIn('id', DB::table(self::BACKUP)->select('id'))
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($twins, $default, $select) {
                DB::transaction(function () use ($rows, $twins, $default, $select) {
                    foreach ($rows as $row) {
                        // the current row, locked: what an admin typed a moment ago is what is read
                        $current = DB::table('wares')->select($select)->where('id', $row->id)->lockForUpdate()->first();
                        if ($current === null || DB::table(self::BACKUP)->where('id', $current->id)->exists()) {
                            continue;
                        }

                        DB::table(self::BACKUP)->insert((array) $current + array_fill_keys(['name', 'name_en', 'title', 'title_en'], null));
                        $this->foldRow($current, $twins, $default);
                    }
                });
            });
    }

    private function foldRow(object $row, array $twins, string $default): void
    {
        foreach (self::TWINS as $twin => $field) {
            if (! in_array($twin, $twins, true)) {
                continue;
            }
            $english = trim((string) ($row->{$twin} ?? ''));
            $own = trim((string) ($row->{$field} ?? ''));
            if ($english === '') {
                continue;
            }
            if ($default === 'en') {
                // the column is the default language's copy: it takes the English text, the Arabic it held becomes the ar value
                DB::table('wares')->where('id', $row->id)->update([$field => $english]);
                $this->put((int) $row->id, $field, 'ar', $own, $english);
            } else {
                if ($own === '') {
                    DB::table('wares')->where('id', $row->id)->update([$field => $english]);
                    $own = $english;
                }
                $this->put((int) $row->id, $field, 'en', $english, $own);
            }
        }
    }

    private function defaultCode(): string
    {
        try {
            return $this->registryDefaultCode();
        } catch (\Throwable) {
            return (string) config('app.locale');
        }
    }

    /** the default language as the language registry answers it: the first enabled row that is the default, else the first enabled one, else the app locale */
    private function registryDefaultCode(): string
    {
        try {
            $first = null;
            foreach (DB::table('languages')->whereNull('deleted_at')->where('is_enabled', 1)->orderBy('id')->get(['code', 'is_default']) as $row) {
                if ($row->is_default) {
                    return $row->code;
                }
                $first ??= $row->code;
            }

            return (string) ($first ?? config('app.locale'));
        } catch (\Throwable) {
            return (string) config('app.locale');   // no languages table yet: the registry is empty
        }
    }

    /** sha1 of "||content.wares.<id>.<field>": the hash a translation key of a content row has always had */
    private function keyHash(int|string $id, string $field): string
    {
        return sha1('' . '|' . '' . '|' . "content.wares.{$id}.{$field}");
    }

    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    /** the key of one field of one product (content kind 2, source 4, active 1): made when missing, its source text brought up to date */
    private function ensureKey(int $wareId, string $field, string $sourceText): object
    {
        $hash = $this->keyHash($wareId, $field);
        $sourceHash = sha1($this->normalize($sourceText));
        $now = now();

        DB::table('translation_keys')->insertOrIgnore([[
            'kind' => 2, 'source' => 4,
            'key_text' => "content.wares.{$wareId}.{$field}", 'key_hash' => $hash,
            'ref_table' => 'wares', 'ref_id' => $wareId, 'ref_field' => $field,
            'source_text' => $sourceText, 'source_hash' => $sourceHash,
            'feature_slug' => null, 'status' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]]);

        $row = DB::table('translation_keys')->where('kind', 2)->where('key_hash', $hash)->lockForUpdate()->first();
        if ($row->source_hash !== $sourceHash || (int) $row->status !== 1) {
            DB::table('translation_keys')->where('id', $row->id)->update([
                'source_text' => $sourceText, 'source_hash' => $sourceHash, 'status' => 1, 'updated_at' => $now,
            ]);
        }

        return (object) ['id' => $row->id, 'source_hash' => $sourceHash];
    }

    private function languageExists(string $code): bool
    {
        return Schema::hasTable('languages') && DB::table('languages')->where('code', $code)->exists();
    }

    private function put(int $wareId, string $field, string $language, string $text, string $source): void
    {
        if ($text === '' || ! $this->languageExists($language)) {
            return;
        }
        $key = $this->ensureKey($wareId, $field, $source);
        if (DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $language)->exists()) {
            return;   // a value somebody already wrote is the owner's: kept as it is
        }
        DB::table('translation_values')->insertOrIgnore([[
            'key_id' => $key->id, 'language_code' => $language, 'text' => $this->normalize($text),
            'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]]);
    }

    private function missing(array $twins): int
    {
        $missing = 0;
        $defaultIsEnglish = $this->defaultCode() === 'en';
        foreach (self::TWINS as $twin => $field) {
            if (! in_array($twin, $twins, true)) {
                continue;
            }
            DB::table(self::BACKUP)->whereNotNull($twin)->where($twin, '!=', '')->orderBy('id')->chunkById(500, function ($rows) use ($field, $defaultIsEnglish, &$missing) {
                foreach ($rows as $row) {
                    $has = DB::table('translation_values as v')
                        ->join('translation_keys as k', 'k.id', '=', 'v.key_id')
                        ->where('k.kind', 2)->where('k.key_hash', $this->keyHash($row->id, $field))
                        ->where('v.language_code', 'en')->where('v.text', '!=', '')
                        ->exists();
                    // the default language IS English: its text is the column's, there is no separate value to find
                    $isDefaultColumn = $defaultIsEnglish && trim((string) DB::table('wares')->where('id', $row->id)->value($field)) !== '';
                    if (! $has && ! $isDefaultColumn) {
                        $missing++;
                    }
                }
            }, 'id');
        }

        return $missing;
    }

    private function hasText(array $twins): bool
    {
        foreach ($twins as $column) {
            if (DB::table('wares')->whereNotNull($column)->where($column, '!=', '')->exists()) {
                return true;
            }
        }

        return false;
    }
};
