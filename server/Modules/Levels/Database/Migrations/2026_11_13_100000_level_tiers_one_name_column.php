<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * level_tiers held a level's name twice: name_ar and name_en. The levels panel has no name box yet; the name is ONE column (the panel's default language), `name`; the other
 * languages come from the translation system.
 *
 *   1. every row is copied whole (id, name_ar, name_en) to level_tiers_names_backup_20261113 (the copy is kept);
 *   2. the old English text becomes a translation value (language en) of the key content.level_tiers.<id>.name (a value somebody already wrote is kept).
 *      When the panel's default language is English the column takes the English text and the old Arabic text becomes the ar value, because the column is
 *      always the default language's copy;
 *   3. name_ar is renamed to name, and name_en is dropped only after every text it held has a value in the translation system (or is the column itself).
 * Safe to run any number of times, and on a database that never had the columns.
 */
return new class extends Migration
{
    private const BACKUP = 'level_tiers_names_backup_20261113';

    public function up(): void
    {
        try {
            $this->changeColumns();
        } finally {
            // rememberForever holds Eloquent models built from the old columns: whatever way this run ended, they are dropped (the next read rebuilds them)
            foreach (['level_tiers', 'levels_chunks', 'level_tiers_grouped_by_type'] as $key) {
                Cache::forget($key);
            }
        }
    }

    private function changeColumns(): void
    {
        if (! Schema::hasTable('level_tiers')) {
            return;
        }

        $hasAr = Schema::hasColumn('level_tiers', 'name_ar');
        $hasEn = Schema::hasColumn('level_tiers', 'name_en');
        if (! $hasAr && ! $hasEn) {
            return;
        }

        $this->backup($hasAr, $hasEn);

        if ($hasAr && ! Schema::hasColumn('level_tiers', 'name')) {
            Schema::table('level_tiers', function (Blueprint $table) {
                $table->renameColumn('name_ar', 'name');
            });
        }

        if (! $hasEn) {
            return;
        }

        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            if (DB::table(self::BACKUP)->whereNotNull('name_en')->where('name_en', '!=', '')->exists()) {
                Log::error('level_tiers.name_en was kept: the translation tables are not there yet. Step: run php artisan migrate again once they are.');

                return;
            }
        } else {
            $this->fold();
            $missing = $this->missing();
            if ($missing > 0) {
                Log::error("level_tiers.name_en was kept: {$missing} name(s) have no translation value. Step: look at " . self::BACKUP . ' and at translation_values (language en) of content.level_tiers.<id>.name, then run php artisan migrate again.');

                return;
            }
        }

        Schema::table('level_tiers', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
    }

    public function down(): void
    {
        // nothing: the copy of the old columns is kept in the backup table; the translations written here stay
    }

    private function backup(bool $hasAr, bool $hasEn): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('name_ar')->nullable();
                $table->text('name_en')->nullable();
            });
        }

        $arColumn = $hasAr ? 'name_ar' : 'name';
        $query = DB::table('level_tiers')
            ->select(['id', DB::raw("`{$arColumn}` as name_ar"), $hasEn ? DB::raw('`name_en` as name_en') : DB::raw('null as name_en')])
            ->whereNotIn('id', DB::table(self::BACKUP)->select('id'));

        DB::table(self::BACKUP)->insertUsing(['id', 'name_ar', 'name_en'], $query);
    }

    private function defaultCode(): string
    {
        try {
            $enabled = DB::table('languages')->whereNull('deleted_at')->where('is_enabled', 1)->orderBy('id')->get(['code', 'is_default']);
            $default = $enabled->firstWhere('is_default', 1) ?? $enabled->first();

            return $default ? (string) $default->code : (string) config('app.locale');
        } catch (\Throwable) {
            return (string) config('app.locale');
        }
    }

    private function languageExists(string $code): bool
    {
        return Schema::hasTable('languages') && DB::table('languages')->where('code', $code)->exists();
    }

    // the content-key and text-normalising logic of the translation layer, written out so this migration needs no application code
    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    private function keyHash(int|string $id): string
    {
        return sha1('||content.level_tiers.' . $id . '.name');
    }

    private function ensureKey(int $id, string $source): object
    {
        $hash = $this->keyHash($id);
        $sourceHash = sha1($this->normalize($source));
        $now = now();

        DB::table('translation_keys')->insertOrIgnore([[
            'kind' => 2, 'source' => 4,
            'key_text' => 'content.level_tiers.' . $id . '.name', 'key_hash' => $hash,
            'ref_table' => 'level_tiers', 'ref_id' => $id, 'ref_field' => 'name',
            'source_text' => $source, 'source_hash' => $sourceHash,
            'feature_slug' => 'levels', 'status' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]]);

        $row = DB::table('translation_keys')->where('kind', 2)->where('key_hash', $hash)->lockForUpdate()->first();

        if ($row->source_hash !== $sourceHash || (int) $row->status !== 1) {
            DB::table('translation_keys')->where('id', $row->id)->update([
                'source_text' => $source, 'source_hash' => $sourceHash, 'status' => 1, 'updated_at' => $now,
            ]);
        }

        return (object) ['id' => $row->id, 'source_hash' => $sourceHash];
    }

    private function put(int $id, string $language, string $text, string $source): void
    {
        if ($text === '' || ! $this->languageExists($language)) {
            return;
        }
        $key = $this->ensureKey($id, $source);
        if (DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $language)->exists()) {
            return;   // a value somebody already wrote is the owner's: kept as it is
        }
        DB::table('translation_values')->insertOrIgnore([[
            'key_id' => $key->id, 'language_code' => $language, 'text' => $this->normalize($text),
            'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]]);
    }

    private function fold(): void
    {
        $default = $this->defaultCode();

        DB::table(self::BACKUP)->select(['id', 'name_ar', 'name_en'])->orderBy('id')->chunkById(200, function ($rows) use ($default) {
            DB::transaction(function () use ($rows, $default) {
                foreach ($rows as $row) {
                    $english = trim((string) ($row->name_en ?? ''));
                    $old = trim((string) ($row->name_ar ?? ''));
                    if ($english === '') {
                        continue;
                    }
                    // the column as it is NOW: a second run, or a name the admin typed after the first one, is never written over
                    $current = trim((string) DB::table('level_tiers')->where('id', $row->id)->value('name'));
                    if ($default === 'en') {
                        if ($current === $old) {
                            DB::table('level_tiers')->where('id', $row->id)->update(['name' => $english]);
                        }
                        $this->put((int) $row->id, 'ar', $old, $english);
                    } else {
                        if ($current === '') {
                            DB::table('level_tiers')->where('id', $row->id)->update(['name' => $english]);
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
                    ->where('k.kind', 2)->where('k.key_hash', $this->keyHash($row->id))
                    ->where('v.language_code', 'en')->where('v.text', '!=', '')
                    ->exists();
                $isDefaultColumn = $default === 'en' && trim((string) DB::table('level_tiers')->where('id', $row->id)->value('name')) !== '';
                if (! $has && ! $isDefaultColumn) {
                    $missing++;
                }
            }
        });

        return $missing;
    }
};
