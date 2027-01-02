<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * family_levels.name_en was a legacy mirror of the English translation of a level's name. Nothing reads it any more (the app never did), so the column goes.
 * Nothing is lost on the way:
 *   1. every row that has an English text is copied whole (id, name, name_en) to f_families__level_names_twin_backup_20261116 BEFORE anything else;
 *   2. every such text is made safe in the translation system: the column's English text WINS where the two differ and is moved
 *      - default language is English: the column becomes the text (name); what the column held before becomes the ar value (a value somebody already wrote is kept);
 *      - any other default: it becomes the en value; an en value that already exists and differs is copied to f_families__level_names_twin_conflicts_20261116 first, then the column text is written over it;
 *      - no English language on this server: the text stays in the backup table only (logged);
 *   3. the column is dropped.
 * The translation tables not being there yet is the one case that stops (an exception: the migration is not recorded, run it again after php artisan feature:upgrade).
 * Safe to run any number of times, and on a database that never had the column.
 */
return new class extends Migration
{
    private const BACKUP = 'f_families__level_names_twin_backup_20261116';

    private const CONFLICTS = 'f_families__level_names_twin_conflicts_20261116';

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

        if (DB::table('family_levels')->whereNotNull('name_en')->where('name_en', '!=', '')->exists()) {
            $this->backup();

            if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
                throw new \RuntimeException('family_levels.name_en was not dropped: the translation tables are not there yet (its texts are in ' . self::BACKUP . '). Step: run php artisan feature:upgrade families once they are, so this migration runs again.');
            }

            $this->converge();
        }

        $this->dropTheColumn();
    }

    public function down(): void
    {
        if (Schema::hasTable('family_levels') && ! Schema::hasColumn('family_levels', 'name_en')) {
            Schema::table('family_levels', function (Blueprint $table) {
                $table->text('name_en')->nullable();
            });
        }
    }

    private function dropTheColumn(): void
    {
        Schema::table('family_levels', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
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

        // created here, before any transaction: a CREATE TABLE inside one would end it
        if (! Schema::hasTable(self::CONFLICTS)) {
            Schema::create(self::CONFLICTS, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('en_value_before')->nullable();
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

    /** the column's English text is the en value; a different value that was there is kept in the conflicts table first */
    private function putEnglish(int $levelId, string $english, string $source): void
    {
        if (! $this->languageExists('en')) {
            return;
        }
        $key = $this->ensureKey($levelId, $source);
        $existing = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->first();
        if ($existing === null) {
            $this->put($levelId, 'en', $english, $source);

            return;
        }
        if ($this->normalize((string) $existing->text) === $english) {
            return;
        }
        DB::table(self::CONFLICTS)->insertOrIgnore([['id' => $levelId, 'en_value_before' => $existing->text, 'name_en' => $english]]);
        DB::table('translation_values')->where('id', $existing->id)->update([
            'text' => $english, 'origin' => self::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'updated_at' => now(),
        ]);
    }

    private function converge(): void
    {
        $default = $this->defaultCode();
        $hasEnglish = $this->languageExists('en');
        $unsafe = 0;

        DB::table('family_levels')->select(['id', 'name', 'name_en'])->whereNotNull('name_en')->where('name_en', '!=', '')->orderBy('id')
            ->chunkById(200, function ($rows) use ($default, $hasEnglish, &$unsafe) {
                DB::transaction(function () use ($rows, $default, $hasEnglish, &$unsafe) {
                    foreach ($rows as $row) {
                        $english = $this->normalize((string) $row->name_en);
                        $current = $this->normalize((string) ($row->name ?? ''));
                        if ($english === '') {
                            continue;
                        }
                        if ($default === 'en') {
                            if ($current !== $english) {
                                DB::table('family_levels')->where('id', $row->id)->update(['name' => $english]);
                                $this->put((int) $row->id, 'ar', $current, $english);
                            }
                        } else {
                            if ($current === '') {
                                DB::table('family_levels')->where('id', $row->id)->update(['name' => $english]);
                                $current = $english;
                            }
                            if ($hasEnglish) {
                                $this->putEnglish((int) $row->id, $english, $current);
                            } else {
                                $unsafe++;
                            }
                        }
                    }
                });
            });

        if ($unsafe > 0) {
            Log::warning("family_levels.name_en: {$unsafe} English text(s) have no English language to go to; they stay in " . self::BACKUP . ' only.');
        }
    }
};
