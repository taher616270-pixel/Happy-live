<?php

use App\Models\I18n\TranslationValue;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One name and one title for a privilege, no language in the column (owner 11-13: one field, translated). vip_privileges kept a pair per
 * text: `name` + `en_name` and `title` + `en_title`. Now `name` and `title` hold the text in the panel's DEFAULT language and every other
 * language is a translation of it (translation_keys / translation_values, key `content.vip_privileges.<id>.name`).
 *
 * Nothing is lost, and the old columns are KEPT in f_vip__privileges_language_backup before they are dropped (down() puts them back):
 *  - the default language's text is the column: an Arabic default keeps `name`, an English default takes `en_name` (the old `name` becomes its
 *    Arabic translation), and any OTHER default language (fr...) takes the English text (or the Arabic one when there is none) with both the
 *    Arabic and the English texts kept as translations of their languages;
 *  - the old column wins over a translation that already exists for the same language and differs: the translation is rewritten to the old
 *    text and the replaced one is saved in the backup row (`replaced`), so nothing an admin typed on the translation page is lost either.
 * The two columns are dropped only after every row is folded and backed up; when the translation tables, the languages the texts need or the
 * backup cannot be made the migration refuses before it writes anything.
 */
return new class extends Migration
{
    private const PAIRS = ['name' => 'en_name', 'title' => 'en_title'];

    private const BACKUP = 'f_vip__privileges_language_backup';

    public function up(): void
    {
        if (! Schema::hasTable('vip_privileges') || ! Schema::hasColumn('vip_privileges', 'en_name') && ! Schema::hasColumn('vip_privileges', 'en_title')) {
            return;
        }
        if (! class_exists(ContentKeys::class) || ! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values') || ! Schema::hasTable('languages')) {
            return;
        }

        $default = $this->defaultLanguage();
        $plan = $this->plan($default);

        $needed = [];
        foreach ($plan as $item) {
            foreach (array_keys($item['translations']) as $code) {
                $needed[$code] = true;
            }
        }
        foreach (array_keys($needed) as $code) {
            if (! DB::table('languages')->where('code', $code)->whereNull('deleted_at')->exists()) {
                throw new RuntimeException("vip_privileges has texts to keep as the '{$code}' translation but that language is not installed: install it, then run this migration again.");
            }
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('privilege_id')->primary();
                $table->text('name')->nullable();
                $table->text('en_name')->nullable();
                $table->text('title')->nullable();
                $table->text('en_title')->nullable();
                $table->longText('replaced')->nullable();
                $table->timestamps();
            });
        }

        DB::transaction(function () use ($plan) {
            $this->backUp();
            foreach ($plan as $item) {
                if ($item['column_text'] !== $item['current']) {
                    DB::table('vip_privileges')->where('id', $item['id'])->update([$item['field'] => $item['column_text']]);
                }
                if ($item['column_text'] === '') {
                    continue;
                }
                $key = ContentKeys::ensure('vip_privileges', $item['id'], $item['field'], $item['column_text']);
                $replaced = [];
                foreach ($item['translations'] as $code => $text) {
                    $existing = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $code)->first();
                    $text = TranslationText::normalize($text);
                    if ($existing === null) {
                        DB::table('translation_values')->insertOrIgnore([[
                            'key_id' => $key->id, 'language_code' => $code, 'text' => $text,
                            'origin' => TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0,
                            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
                        ]]);
                    } elseif (TranslationText::normalize((string) $existing->text) !== $text) {
                        $replaced[] = ['field' => $item['field'], 'language' => $code, 'text' => (string) $existing->text];
                        DB::table('translation_values')->where('id', $existing->id)->update([
                            'text' => $text, 'origin' => TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0,
                            'source_hash' => $key->source_hash, 'updated_at' => now(),
                        ]);
                    }
                }
                if ($replaced !== []) {
                    $old = json_decode((string) DB::table(self::BACKUP)->where('privilege_id', $item['id'])->value('replaced'), true) ?: [];
                    DB::table(self::BACKUP)->where('privilege_id', $item['id'])->update(['replaced' => json_encode(array_merge($old, $replaced), JSON_UNESCAPED_UNICODE)]);
                }
            }
        });

        Schema::table('vip_privileges', function (Blueprint $table) {
            foreach (self::PAIRS as $twin) {
                if (Schema::hasColumn('vip_privileges', $twin)) {
                    $table->dropColumn($twin);
                }
            }
        });
    }

    /** the old values of every row, as they are before this migration touches them (a second run never overwrites a backup) */
    private function backUp(): void
    {
        $columns = ['id', 'name', 'title'];
        foreach (self::PAIRS as $twin) {
            if (Schema::hasColumn('vip_privileges', $twin)) {
                $columns[] = $twin;
            }
        }
        foreach (DB::table('vip_privileges')->orderBy('id')->get($columns) as $row) {
            DB::table(self::BACKUP)->insertOrIgnore([[
                'privilege_id' => $row->id, 'name' => $row->name, 'en_name' => $row->en_name ?? null,
                'title' => $row->title, 'en_title' => $row->en_title ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]]);
        }
    }

    /** @return list<array{id:int,field:string,current:string,column_text:string,translations:array<string,string>}> */
    private function plan(string $default): array
    {
        $plan = [];
        $columns = ['id'];
        foreach (self::PAIRS as $field => $twin) {
            $columns[] = $field;
            if (Schema::hasColumn('vip_privileges', $twin)) {
                $columns[] = $twin;
            }
        }
        foreach (DB::table('vip_privileges')->orderBy('id')->get($columns) as $row) {
            foreach (self::PAIRS as $field => $twin) {
                $arabic = trim((string) ($row->{$field} ?? ''));
                $english = trim((string) ($row->{$twin} ?? ''));
                $column = match (true) {
                    $default === 'ar' => $arabic !== '' ? $arabic : $english,
                    default => $english !== '' ? $english : $arabic,   // English, and any other default language: the English text is the source
                };
                $translations = [];
                foreach (['ar' => $arabic, 'en' => $english] as $code => $text) {
                    if ($code !== $default && $text !== '' && $text !== $column) {
                        $translations[$code] = $text;
                    }
                }
                $plan[] = [
                    'id' => (int) $row->id, 'field' => $field, 'current' => (string) ($row->{$field} ?? ''),
                    'column_text' => $column, 'translations' => $translations,
                ];
            }
        }

        return array_values(array_filter($plan, fn (array $i) => $i['translations'] !== [] || $i['column_text'] !== $i['current']));
    }

    private function defaultLanguage(): string
    {
        $code = DB::table('languages')->where('is_default', 1)->whereNull('deleted_at')->value('code');

        return is_string($code) && $code !== '' ? $code : 'en';
    }

    public function down(): void
    {
        Schema::table('vip_privileges', function (Blueprint $table) {
            if (! Schema::hasColumn('vip_privileges', 'en_name')) {
                $table->text('en_name')->nullable();
            }
            if (! Schema::hasColumn('vip_privileges', 'en_title')) {
                $table->string('en_title')->nullable();
            }
        });
        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }
        foreach (DB::table(self::BACKUP)->get() as $row) {
            DB::table('vip_privileges')->where('id', $row->privilege_id)->update([
                'name' => $row->name, 'en_name' => $row->en_name, 'title' => $row->title, 'en_title' => $row->en_title,
            ]);
            foreach (json_decode((string) $row->replaced, true) ?: [] as $r) {
                $hash = ContentKeys::hash('vip_privileges', $row->privilege_id, $r['field']);
                $keyId = DB::table('translation_keys')->where('kind', 2)->where('key_hash', $hash)->value('id');
                if ($keyId !== null) {
                    DB::table('translation_values')->where('key_id', $keyId)->where('language_code', $r['language'])->update(['text' => $r['text'], 'updated_at' => now()]);
                }
            }
        }
    }
};
