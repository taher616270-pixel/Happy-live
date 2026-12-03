<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * wares.name_en / wares.title_en (the English twin of a product's name and title) go: the product has ONE name and ONE title (the default
 * language's) and every other language is a translation. The fold migration of 2026-11-08 already copied the twins into the translation system;
 * it is run once more here (it folds only the products it has not folded yet), and then, for every product that still has a twin text:
 *   1. the twin columns of ALL such products are copied whole to f_mall__wares_twin_columns_backup_20261113 (nothing is lost whatever happens next);
 *   2. a twin that differs from the translation is the text somebody typed AFTER the fold (the VIP form wrote the column directly): the twin wins.
 *      Default language other than English: it becomes the English value. English as the default: the product's own column IS the default
 *      language's text and the column wins: a product's own `name` / `title` that differs from the twin is never overwritten (an admin may
 *      have edited it after the fold); the twin stays in the backup, which also keeps the own columns, and the conflict is logged;
 *   3. the columns are dropped.
 * A server with no English language row has nowhere to put the English text: it stays in the backup table only (logged), and the columns are
 * dropped all the same, so a rerun never has anything left to wait for. A value that should have been written and is not stops the migration
 * (it is not recorded as run): fix the cause and run php artisan migrate again.
 */
return new class extends Migration
{
    private const BACKUP = 'f_mall__wares_twin_columns_backup_20261113';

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

        $tables = Schema::hasTable('translation_keys') && Schema::hasTable('translation_values');
        if ($tables) {
            (require __DIR__ . '/2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations.php')->up();
        }

        $this->backup($twins);

        if ($tables && $this->languageExists('en')) {
            $this->reconcile($twins);
        } elseif ($this->hasText($twins)) {
            Log::error('wares.name_en / title_en: there is no English language row, the English texts stay in ' . self::BACKUP . ' only. Step: add the English language, then copy the texts from that table to the translation page.');
        }

        Schema::table('wares', function (Blueprint $table) use ($twins) {
            $table->dropColumn($twins);
        });
    }

    public function down(): void
    {
        Schema::table('wares', function (Blueprint $table) {
            foreach (array_keys(self::TWINS) as $column) {
                if (! Schema::hasColumn('wares', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });
    }

    private function backup(array $twins): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->text('name_en')->nullable();
                $table->text('title_en')->nullable();
            });
        }
        foreach (['name', 'title'] as $own) {
            if (! Schema::hasColumn(self::BACKUP, $own)) {
                Schema::table(self::BACKUP, fn (Blueprint $table) => $table->text($own)->nullable());
            }
        }
        $select = array_merge(['id', 'name', 'title'], $twins);
        DB::table('wares')->select($select)->where(function ($q) use ($twins) {
            foreach ($twins as $column) {
                $q->orWhere(fn ($w) => $w->whereNotNull($column)->where($column, '!=', ''));
            }
        })->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table(self::BACKUP)->insertOrIgnore([(array) $row]);
                DB::table(self::BACKUP)->where('id', $row->id)->whereNull('name')->whereNull('title')->update(['name' => $row->name, 'title' => $row->title]);
            }
        }, 'id');
    }

    private function reconcile(array $twins): void
    {
        $defaultIsEnglish = $this->defaultCode() === 'en';
        foreach ($twins as $twin) {
            $field = self::TWINS[$twin];
            DB::table('wares')->whereNotNull($twin)->where($twin, '!=', '')->select(['id', $field, $twin])->orderBy('id')
                ->chunkById(200, function ($rows) use ($twin, $field, $defaultIsEnglish) {
                    foreach ($rows as $row) {
                        $text = $this->normalize((string) $row->{$twin});
                        if ($text === '') {
                            continue;
                        }
                        DB::transaction(fn () => $defaultIsEnglish ? $this->takeAsColumn($row->id, $field, $text) : $this->takeAsEnglishValue($row->id, $field, $text));
                    }
                }, 'id');
        }
    }

    private function takeAsColumn(int|string $id, string $field, string $text): void
    {
        $current = DB::table('wares')->where('id', $id)->lockForUpdate()->value($field);
        $own = $this->normalize((string) $current);
        if ($own !== '') {
            if ($own !== $text) {
                Log::warning("wares.{$id}.{$field}: the own column differs from the English twin; the column wins, the twin is kept in " . self::BACKUP . '.');
            }

            return;
        }
        DB::table('wares')->where('id', $id)->update([$field => $text]);
        DB::table('translation_keys')->where('kind', 2)->where('key_hash', $this->keyHash($id, $field))
            ->update(['source_text' => $text, 'source_hash' => sha1($text), 'updated_at' => now()]);
    }

    private function takeAsEnglishValue(int|string $id, string $field, string $text): void
    {
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', $this->keyHash($id, $field))->lockForUpdate()->first();
        if ($key === null) {
            throw new RuntimeException("wares.{$id}.{$field}: the English text has no translation key. Step: run php artisan migrate again after looking at " . self::BACKUP . '.');
        }
        $value = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->lockForUpdate()->first();
        if ($value === null) {
            DB::table('translation_values')->insert([
                'key_id' => $key->id, 'language_code' => 'en', 'text' => $text,
                'origin' => 2, 'reviewed' => 1, 'quarantined' => 0,
                'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } elseif ($this->normalize((string) $value->text) !== $text) {
            DB::table('translation_values')->where('id', $value->id)->update(['text' => $text, 'reviewed' => 1, 'quarantined' => 0, 'updated_at' => now()]);
        }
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

    private function languageExists(string $code): bool
    {
        return Schema::hasTable('languages') && DB::table('languages')->where('code', $code)->exists();
    }

    private function keyHash(int|string $id, string $field): string
    {
        return sha1("||content.wares.{$id}.{$field}");
    }

    private function normalize(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    private function defaultCode(): string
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
            return (string) config('app.locale');
        }
    }
};
